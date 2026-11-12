<?php

namespace App\Domain\Tournament;

use InvalidArgumentException;

/**
 * Running head-to-head totals for one unordered pair of teams.
 *
 * The pair is normalised so that `teamA` is always the lower id, which makes
 * pair keys stable regardless of which side hosted a given match.
 */
final class TeamPairTally
{
    public readonly int $teamA;

    public readonly int $teamB;

    private int $winsA = 0;

    private int $winsB = 0;

    private int $goalsA = 0;

    private int $goalsB = 0;

    private int $awayGoalsA = 0;

    private int $awayGoalsB = 0;

    private int $played = 0;

    public function __construct(int $teamOne, int $teamTwo)
    {
        if ($teamOne === $teamTwo) {
            throw new InvalidArgumentException('A head-to-head needs two distinct teams.');
        }

        $this->teamA = min($teamOne, $teamTwo);
        $this->teamB = max($teamOne, $teamTwo);
    }

    /**
     * @param  iterable<PlayedMatch>  $matches
     */
    public static function of(int $teamOne, int $teamTwo, iterable $matches = []): self
    {
        $tally = new self($teamOne, $teamTwo);

        foreach ($matches as $match) {
            $tally->add($match);
        }

        return $tally;
    }

    /** Stable key for this pair, e.g. "3-7". */
    public function key(): string
    {
        return $this->teamA.'-'.$this->teamB;
    }

    public function add(PlayedMatch $match): self
    {
        if (! $match->involves($this->teamA) || ! $match->involves($this->teamB)) {
            throw new InvalidArgumentException("Match does not belong to pair {$this->key()}.");
        }

        $this->played++;

        $this->goalsA += $match->goalsFor($this->teamA);
        $this->goalsB += $match->goalsFor($this->teamB);
        $this->awayGoalsA += $match->awayGoalsFor($this->teamA);
        $this->awayGoalsB += $match->awayGoalsFor($this->teamB);

        match ($match->winnerId()) {
            $this->teamA => $this->winsA++,
            $this->teamB => $this->winsB++,
            default => null,
        };

        return $this;
    }

    public function played(): int
    {
        return $this->played;
    }

    public function winsFor(int $teamId): int
    {
        return $this->pick($teamId, $this->winsA, $this->winsB);
    }

    public function goalsFor(int $teamId): int
    {
        return $this->pick($teamId, $this->goalsA, $this->goalsB);
    }

    public function awayGoalsFor(int $teamId): int
    {
        return $this->pick($teamId, $this->awayGoalsA, $this->awayGoalsB);
    }

    public function opponentOf(int $teamId): int
    {
        return $teamId === $this->teamA ? $this->teamB : $this->teamA;
    }

    private function pick(int $teamId, int $forA, int $forB): int
    {
        return match ($teamId) {
            $this->teamA => $forA,
            $this->teamB => $forB,
            default => throw new InvalidArgumentException("Team {$teamId} is not part of pair {$this->key()}."),
        };
    }
}
