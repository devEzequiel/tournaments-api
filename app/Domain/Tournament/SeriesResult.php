<?php

namespace App\Domain\Tournament;

/**
 * Resolves a two-legged playoff series that may go to a third, decisive game.
 *
 * Rules, in order:
 *  1. A team with two wins has won the series.
 *  2. After both legs, if the win counts differ, the team with more wins has
 *     won (this covers one win plus one draw).
 *  3. After both legs with the win counts level, away goals decide.
 *  4. If away goals are level too, the series needs a third game.
 *  5. Once the third game is played its own result decides, including a
 *     penalty shootout.
 *
 * The legs must be supplied in the order they were played.
 */
final class SeriesResult
{
    private readonly TeamPairTally $tally;

    /** @var list<PlayedMatch> */
    private readonly array $matches;

    /**
     * @param  iterable<PlayedMatch>  $matches  Chronological.
     */
    public function __construct(int $teamOne, int $teamTwo, iterable $matches)
    {
        $this->matches = array_values([...$matches]);
        $this->tally = TeamPairTally::of($teamOne, $teamTwo, $this->matches);
    }

    public function teams(): TeamPairTally
    {
        return $this->tally;
    }

    public function winnerId(): ?int
    {
        $a = $this->tally->teamA;
        $b = $this->tally->teamB;

        $winsA = $this->tally->winsFor($a);
        $winsB = $this->tally->winsFor($b);

        if ($winsA >= 2) {
            return $a;
        }

        if ($winsB >= 2) {
            return $b;
        }

        // A decisive third game overrides the aggregate picture entirely.
        if ($decider = $this->deciderMatch()) {
            return $decider->winnerId();
        }

        if ($this->tally->played() < 2) {
            return null;
        }

        if ($winsA !== $winsB) {
            return $winsA > $winsB ? $a : $b;
        }

        $awayA = $this->tally->awayGoalsFor($a);
        $awayB = $this->tally->awayGoalsFor($b);

        if ($awayA !== $awayB) {
            return $awayA > $awayB ? $a : $b;
        }

        return null;
    }

    public function isDecided(): bool
    {
        return $this->winnerId() !== null;
    }

    public function loserId(): ?int
    {
        $winner = $this->winnerId();

        return $winner === null ? null : $this->tally->opponentOf($winner);
    }

    /**
     * True when both legs are played, they left the series level, and no third
     * game has been played yet.
     */
    public function needsDecider(): bool
    {
        return $this->tally->played() === 2 && $this->winnerId() === null;
    }

    private function deciderMatch(): ?PlayedMatch
    {
        return $this->matches[2] ?? null;
    }
}
