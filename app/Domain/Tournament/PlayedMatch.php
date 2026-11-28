<?php

namespace App\Domain\Tournament;

use InvalidArgumentException;

/**
 * A single completed match, as the rule engine sees it.
 *
 * Deliberately free of Eloquent so every tournament rule can be unit-tested
 * without a database. Build one from a Fixture via Fixture::toPlayedMatch().
 */
final readonly class PlayedMatch
{
    public function __construct(
        public int $homeTeamId,
        public int $awayTeamId,
        public int $homeGoals,
        public int $awayGoals,
        public bool $decidedByPenalty = false,
        public ?int $homePenalties = null,
        public ?int $awayPenalties = null,
        public ?int $penaltyWinnerTeamId = null,
    ) {
        if ($homeTeamId === $awayTeamId) {
            throw new InvalidArgumentException('A match cannot have the same team on both sides.');
        }

        if ($penaltyWinnerTeamId !== null && ! in_array($penaltyWinnerTeamId, [$homeTeamId, $awayTeamId], true)) {
            throw new InvalidArgumentException('The penalty winner must be one of the teams in the match.');
        }
    }

    /**
     * The winning team's id, or null if the match is genuinely drawn.
     *
     * A penalty shootout only breaks the tie when the shootout score is
     * recorded and not itself level.
     */
    public function winnerId(): ?int
    {
        if ($this->homeGoals > $this->awayGoals) {
            return $this->homeTeamId;
        }

        if ($this->awayGoals > $this->homeGoals) {
            return $this->awayTeamId;
        }

        if ($this->decidedByPenalty && $this->homePenalties !== null && $this->awayPenalties !== null) {
            if ($this->homePenalties > $this->awayPenalties) {
                return $this->homeTeamId;
            }

            if ($this->awayPenalties > $this->homePenalties) {
                return $this->awayTeamId;
            }
        }

        if ($this->decidedByPenalty) {
            return $this->penaltyWinnerTeamId;
        }

        return null;
    }

    public function involves(int $teamId): bool
    {
        return $this->homeTeamId === $teamId || $this->awayTeamId === $teamId;
    }

    /** Goals scored by the given team in this match. */
    public function goalsFor(int $teamId): int
    {
        return match ($teamId) {
            $this->homeTeamId => $this->homeGoals,
            $this->awayTeamId => $this->awayGoals,
            default => throw new InvalidArgumentException("Team {$teamId} did not play in this match."),
        };
    }

    /** Goals the given team scored *away from home*, which is 0 when it hosted. */
    public function awayGoalsFor(int $teamId): int
    {
        return $teamId === $this->awayTeamId ? $this->awayGoals : 0;
    }
}
