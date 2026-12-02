<?php

namespace App\Modules\Fixture;

use App\Contracts\FixtureContract;
use App\Models\Award;
use App\Models\Championship;
use App\Models\Fixture;
use App\Models\Goal;
use App\Models\PlayerRate;
use App\Models\Team;
use App\Models\TeamPlayer;
use App\Modules\Championship\ChampionshipAnalyticService;
use App\Modules\Championship\FinalRoundGeneratorService;
use App\Modules\Championship\PlayoffGeneratorService;
use App\Services\BaseService;
use App\Support\Exceptions\RecordNotFound;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FixtureService extends BaseService implements FixtureContract
{
    private Championship $championship;

    public function __construct(Championship $championship)
    {
        parent::__construct(new Fixture);
        $this->championship = $championship;
    }

    /**
     * @throws RecordNotFound
     */
    public function findFixture(int $fixture_id)
    {
        $fixture = Fixture::query()
            ->where('id', $fixture_id)
            ->with('awayTeam', 'homeTeam')
            ->first();

        if (! $fixture) {
            throw RecordNotFound::fixture($fixture_id);
        }

        return $fixture;
    }

    public function getAllFixtures(int $championship_id): Collection|array
    {
        return $this->model::query()
            ->with('homeTeam', 'awayTeam')
            ->where('championship_id', $championship_id)
            ->get();
    }

    public function getFixturesWithBasicInfo(int $championship_id): array
    {
        $fixtures = $this->model::query()
            ->join('teams as home_team', 'fixtures.home_team_id', '=', 'home_team.id')
            ->join('teams as away_team', 'fixtures.away_team_id', '=', 'away_team.id')
            ->select([
                'fixtures.id',
                'fixtures.home_team_id',
                'fixtures.away_team_id',
                'home_team.name as home_team_name',
                'away_team.name as away_team_name',
                'home_team.first_color as home_team_color',
                'home_team.second_color as home_team_second_color',
                'away_team.first_color as away_team_color',
                'away_team.second_color as away_team_second_color',
                'fixtures.round_number',
                'fixtures.game_number',
                'fixtures.home_goals',
                'fixtures.away_goals',
                'fixtures.played_at',
                'fixtures.is_playoff',
                'fixtures.playoff_stage',
                'fixtures.playoff_game_number',
                'fixtures.penalty_winner_team_id',
                'fixtures.is_played',
            ])
            ->where('fixtures.championship_id', $championship_id)
            ->orderBy('fixtures.round_number', 'ASC')
            ->orderBy('fixtures.game_number', 'ASC')
            ->get();

        $championship = Championship::find($championship_id);
        $champion = null;

        if ($championship?->finished_at) {
            $playoffService = new PlayoffGeneratorService(new ChampionshipAnalyticService(new Championship));
            $championId = $playoffService->getChampion($championship_id);

            if ($championId) {
                $champion = Team::find($championId);
            }
        }

        return [
            'fixtures' => $fixtures,
            'champion' => $champion ? [
                'id' => $champion->id,
                'name' => $champion->name,
                'first_color' => $champion->first_color,
                'second_color' => $champion->second_color,
            ] : null,
        ];
    }

    public function getUnplayedFixtures(int $championship_id): Collection|array
    {
        return $this->model::query()
            ->leftJoin('teams as home_team', 'fixtures.home_team_id', '=', 'home_team.id')
            ->leftJoin('teams as away_team', 'fixtures.away_team_id', '=', 'away_team.id')
            ->select([
                'fixtures.id',
                'home_team.name as home_team_name',
                'home_team.id as home_team_id',
                'away_team.name as away_team_name',
                'away_team.id as away_team_id',
                'home_team.first_color as home_team_color',
                'home_team.second_color as home_team_second_color',
                'away_team.first_color as away_team_color',
                'away_team.second_color as away_team_second_color',
                'fixtures.round_number',
                'fixtures.game_number',
                'fixtures.is_playoff',
                'fixtures.playoff_stage',
                'fixtures.playoff_game_number',
            ])
            ->orderBy('fixtures.round_number', 'ASC')
            ->orderBy('fixtures.game_number', 'ASC')
            ->where('fixtures.championship_id', $championship_id)
            ->where('fixtures.is_played', false)
            ->get();
    }

    public function playMatch(array $data)
    {
        $fixture = $this->model::find($data['fixture_id']);
        if (! $fixture) {
            throw RecordNotFound::fixture($data['fixture_id']);
        }

        if ($fixture->is_played) {
            throw new \DomainException('Esta partida já foi registrada e não pode ser alterada.');
        }

        $this->validateMatchData($fixture, $data);

        return DB::transaction(function () use ($fixture, $data) {
            $fixture->update([
                'home_goals' => $data['home_goals'],
                'away_goals' => $data['away_goals'],
                'is_played' => true,
                'played_at' => now(),
                'decided_by_penalty' => $data['decided_by_penalty'] ?? false,
                'penalty_winner_team_id' => $data['penalty_winner_team_id'] ?? null,
            ]);

            // A presença de uma lista vazia significa que os eventos foram revisados e removidos.
            if (array_key_exists('goals', $data)) {
                Goal::query()->where('fixture_id', $fixture->id)->delete();

                foreach ($data['goals'] ?? [] as $goal) {
                    Goal::query()->create([
                        'fixture_id' => $fixture->id,
                        'scorer_id' => $goal['scorer_id'] ?? null,
                        'assist_id' => $goal['assist_id'] ?? null,
                    ]);
                }
            }

            if (array_key_exists('rates', $data)) {
                PlayerRate::query()->where('fixture_id', $fixture->id)->delete();

                foreach ($data['rates'] ?? [] as $rate) {
                    PlayerRate::query()->create([
                        'fixture_id' => $fixture->id,
                        'player_id' => $rate['player_id'],
                        'rate' => $rate['rate'],
                    ]);
                }
            }

            $champ = Championship::findOrFail($fixture->championship_id);

            // Verifica se deve gerar automaticamente a rodada final
            $finalRoundGenerated = $this->checkAndGenerateFinalRound($champ);

            // Verifica se é um jogo de playoff e se precisa gerar terceiro jogo
            if ($fixture->is_playoff) {
                $playoffService = new PlayoffGeneratorService(new ChampionshipAnalyticService(new Championship));
                $playoffService->checkAndCreateDecisiveGame($fixture->id);
            }

            // Verifica se todos os jogos da fase de grupos terminaram e tem playoffs
            $playoffsGenerated = false;
            Log::info('Verificando geração de playoffs', [
                'championship_id' => $champ->id,
                'has_playoffs' => $champ->playoffs,
                'playoff_type' => $champ->playoff_type,
            ]);

            if ($champ->playoffs && $champ->playoff_type) {
                $regularSeasonEnded = ! Fixture::where('championship_id', $champ->id)
                    ->where(function ($query) {
                        $query->where('is_playoff', false)
                            ->orWhereNull('is_playoff');
                    })
                    ->where('is_played', false)
                    ->exists();

                $playoffNotStarted = ! Fixture::where('championship_id', $champ->id)
                    ->where('is_playoff', true)
                    ->exists();

                Log::info('Status da temporada regular', [
                    'championship_id' => $champ->id,
                    'regular_season_ended' => $regularSeasonEnded,
                    'playoff_not_started' => $playoffNotStarted,
                ]);

                if ($regularSeasonEnded && $playoffNotStarted) {
                    Log::info('Gerando playoffs', [
                        'championship_id' => $champ->id,
                        'playoff_type' => $champ->playoff_type,
                    ]);
                    $playoffService = new PlayoffGeneratorService(new ChampionshipAnalyticService(new Championship));
                    $playoffService->generatePlayoffs($champ->id);
                    $playoffsGenerated = true;
                }
            }

            $has_fixtures = Fixture::query()
                ->where('championship_id', $fixture->championship_id)
                ->where('is_played', false)
                ->get();

            // Verifica se o campeonato terminou (sem partidas pendentes)
            if (! $has_fixtures->count()) {
                // Para campeonatos COM playoffs, verifica se a final foi concluída
                if ($champ->playoffs) {
                    $finalCompleted = Fixture::where('championship_id', $champ->id)
                        ->where('is_playoff', true)
                        ->where('playoff_stage', 'final')
                        ->where('is_played', true)
                        ->count();

                    $totalFinalGames = Fixture::where('championship_id', $champ->id)
                        ->where('is_playoff', true)
                        ->where('playoff_stage', 'final')
                        ->count();

                    // Se todas as finais foram jogadas, marca como finalizado
                    if ($finalCompleted > 0 && $finalCompleted === $totalFinalGames) {
                        $champ->update(['finished_at' => now()]);

                        $has_awards = Award::where('championship_id', $fixture->championship_id)->exists();

                        if (! $has_awards) {
                            $this->saveAwards($fixture);
                        }
                    }
                } else {
                    // Campeonatos SEM playoffs
                    $champ->update(['finished_at' => now()]);

                    if (! Award::where('championship_id', $fixture->championship_id)->exists()) {
                        $this->saveAwards($fixture);
                    }
                }
            }

            return [
                'success' => true,
                'final_round_generated' => $finalRoundGenerated,
                'playoffs_generated' => $playoffsGenerated,
            ];
        });
    }

    private function validateMatchData(Fixture $fixture, array $data): void
    {
        if (array_key_exists('goals', $data) && count($data['goals']) !== $data['home_goals'] + $data['away_goals']) {
            throw new \DomainException('A quantidade de eventos de gol deve ser igual ao placar informado.');
        }

        $teamIds = [$fixture->home_team_id, $fixture->away_team_id];
        $playerIds = collect($data['goals'] ?? [])
            ->flatMap(fn (array $goal) => [$goal['scorer_id'] ?? null, $goal['assist_id'] ?? null])
            ->merge(collect($data['rates'] ?? [])->pluck('player_id'))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique();

        if ($playerIds->isNotEmpty()) {
            $eligiblePlayers = TeamPlayer::query()
                ->whereIn('team_id', $teamIds)
                ->where('current_team', true)
                ->whereIn('player_id', $playerIds)
                ->pluck('player_id')
                ->unique();

            if ($eligiblePlayers->count() !== $playerIds->count()) {
                throw new \DomainException('Gols, assistências e avaliações devem pertencer a jogadores dos times da partida.');
            }
        }

        $decidedByPenalty = (bool) ($data['decided_by_penalty'] ?? false);
        if (! $decidedByPenalty) {
            return;
        }

        if (! $fixture->is_playoff || $fixture->playoff_game_number !== 3 || $data['home_goals'] !== $data['away_goals']) {
            throw new \DomainException('Pênaltis só podem decidir o terceiro jogo de uma série de playoff empatado.');
        }

        $winnerId = (int) ($data['penalty_winner_team_id'] ?? 0);
        if (! in_array($winnerId, $teamIds, true)) {
            throw new \DomainException('Informe qual dos dois times venceu nos pênaltis.');
        }
    }

    /**
     * Verifica e gera automaticamente a rodada final se necessário
     * Retorna true se a rodada final foi gerada
     */
    private function checkAndGenerateFinalRound(Championship $championship): bool
    {
        // Verifica se o campeonato tem número ímpar de rodadas
        if ($championship->rounds % 2 === 0 || $championship->rounds === 1) {
            return false;
        }

        $finalRound = $championship->rounds;

        // Verifica se a rodada final já foi gerada
        $finalRoundExists = Fixture::where('championship_id', $championship->id)
            ->where('round_number', $finalRound)
            ->exists();

        if ($finalRoundExists) {
            return false;
        }

        // Verifica se todas as rodadas anteriores foram jogadas
        $unplayedPreviousMatches = Fixture::where('championship_id', $championship->id)
            ->where('round_number', '<', $finalRound)
            ->where('is_played', false)
            ->count();

        if ($unplayedPreviousMatches === 0) {
            // Todas as rodadas anteriores foram jogadas - gera a rodada final
            try {
                FinalRoundGeneratorService::generateFinalRound($championship->id);

                return true;
            } catch (\Exception $e) {
                // Log do erro mas não interrompe o fluxo
                Log::warning('Erro ao gerar rodada final automaticamente: '.$e->getMessage());

                return false;
            }
        }

        return false;
    }

    private function saveAwards(Fixture $fixture)
    {
        $championshipId = $fixture->championship_id;
        $championship = Championship::find($championshipId);

        // Determinar o campeão
        $champion = null;
        if ($championship->playoffs) {
            // Para campeonatos com playoffs, usar o serviço de playoffs
            $playoffService = new PlayoffGeneratorService(
                new ChampionshipAnalyticService(new Championship)
            );
            $champion = $playoffService->getChampion($championshipId);
        } else {
            // Para campeonatos sem playoffs, o primeiro colocado na tabela
            $analyticService = new ChampionshipAnalyticService(new Championship);
            $standings = $analyticService->getStanding($championshipId);
            $champion = $standings->first()?->team_id;
        }

        // Melhor jogador (Best Player): jogador com a melhor média de notas
        $bestPlayer = DB::table('player_rates')
            ->join('fixtures', 'player_rates.fixture_id', '=', 'fixtures.id')
            ->where('fixtures.championship_id', $championshipId)
            ->select('player_rates.player_id', DB::raw('AVG(player_rates.rate) as average_rate'))
            ->groupBy('player_rates.player_id')
            ->orderByDesc('average_rate')
            ->first();

        // Artilheiro (Golden Boot): jogador com mais gols
        $goldenBoot = DB::table('goals')
            ->join('fixtures', 'goals.fixture_id', '=', 'fixtures.id')
            ->where('fixtures.championship_id', $championshipId)
            ->whereNotNull('goals.scorer_id')
            ->select('goals.scorer_id', DB::raw('COUNT(goals.scorer_id) as goal_count'))
            ->groupBy('goals.scorer_id')
            ->orderByDesc('goal_count')
            ->first();

        // Melhor assistente (Playmaker): jogador com mais assistências
        $playmaker = DB::table('goals')
            ->join('fixtures', 'goals.fixture_id', '=', 'fixtures.id')
            ->where('fixtures.championship_id', $championshipId)
            ->whereNotNull('goals.assist_id')
            ->select('goals.assist_id', DB::raw('COUNT(goals.assist_id) as assist_count'))
            ->groupBy('goals.assist_id')
            ->orderByDesc('assist_count')
            ->first();

        Award::query()->updateOrCreate(['championship_id' => $championshipId], [
            'first_place' => $champion,
            'best_player' => $bestPlayer?->player_id,
            'golden_boot' => $goldenBoot?->scorer_id,
            'playmaker' => $playmaker?->assist_id,
        ]);
    }

    private function processPlayoffs($championship): void
    {
        $classifiedTeams = $this->getTopTeams($championship, $this->determinePlayoffTeamsCount($championship->rounds));

        $this->createPlayoffFixtures($championship, $classifiedTeams);
    }

    private function getTopTeams(Championship $championship, $limit)
    {
        return Team::select('teams.*')
            ->join('fixtures as home_fixtures', function ($join) use ($championship) {
                $join->on('teams.id', '=', 'home_fixtures.home_team_id')
                    ->where('home_fixtures.championship_id', $championship->id)
                    ->where('home_fixtures.is_played', true);
            })
            ->leftJoin('fixtures as away_fixtures', function ($join) use ($championship) {
                $join->on('teams.id', '=', 'away_fixtures.away_team_id')
                    ->where('away_fixtures.championship_id', $championship->id)
                    ->where('away_fixtures.is_played', true);
            })
            ->selectRaw('
        teams.*,
        COALESCE(SUM(
            CASE
                WHEN home_fixtures.home_goals > home_fixtures.away_goals THEN 3
                WHEN home_fixtures.home_goals = home_fixtures.away_goals THEN 1
                ELSE 0
            END
        ) + SUM(
            CASE
                WHEN away_fixtures.away_goals > away_fixtures.home_goals THEN 3
                WHEN away_fixtures.away_goals = away_fixtures.home_goals THEN 1
                ELSE 0
            END
        ), 0) AS points,
        COALESCE(SUM(home_fixtures.home_goals - home_fixtures.away_goals), 0) + COALESCE(SUM(away_fixtures.away_goals - away_fixtures.home_goals), 0) AS goal_difference,
        COALESCE(SUM(away_fixtures . away_goals), 0) as away_goals_scored
    ')
            ->groupBy('teams.id')
            ->orderByDesc('points')
            ->orderByDesc('goal_difference')
            ->orderByDesc('away_goals_scored')
            ->limit($limit)
            ->get();
    }

    private function createPlayoffFixtures(Championship $championship, $classifiedTeams): void
    {

        $firstIndex = 0;
        $lastIndex = count($classifiedTeams) - 1;

        while ($firstIndex < $lastIndex) {
            $homeTeam = $classifiedTeams[$firstIndex];
            $awayTeam = $classifiedTeams[$lastIndex];

            // Create a new fixture for the playoffs with homeTeam and awayTeam
            $this->model::create([
                'home_team_id' => $homeTeam->id,
                'away_team_id' => $awayTeam->id,
                'championship_id' => $championship->id,
                'is_played' => false,
                'playoff_round' => 1,
            ]);

            $firstIndex++;
            $lastIndex--;
        }

    }

    private function createNextPlayoffRound(Championship $championship, $classifiedTeams, int $currentRound)
    {
        $nextRound = $currentRound + 1;
        $firstIndex = 0;
        $lastIndex = count($classifiedTeams) - 1;

        while ($firstIndex < $lastIndex) {
            $homeTeam = $classifiedTeams[$firstIndex];
            $awayTeam = $classifiedTeams[$lastIndex];

            // Create a new fixture for the next round of playoffs with homeTeam and awayTeam
            $this->model::create([
                'home_team_id' => $homeTeam->id,
                'away_team_id' => $awayTeam->id,
                'championship_id' => $championship->id,
                'is_played' => false,
                'playoff_round' => $nextRound,
            ]);

            $firstIndex++;
            $lastIndex--;
        }

        return true;
    }

    private function determinePlayoffTeamsCount(int $playoff_rounds): int
    {
        switch ($playoff_rounds) {
            case 1:
                return 2; // Final
            case 2:
                return 4; // Semifinals
            case 3:
                return 8; // Quarterfinals
            default:
                throw new \InvalidArgumentException('Invalid number of playoff rounds.');
        }
    }
}
