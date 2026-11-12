<?php

namespace App\Domain\Tournament;

/**
 * The one implementation of "who has earned the advantage between these two
 * teams", used for deciding home advantage in a generated decider match.
 *
 * Cascade: more head-to-head wins, then higher aggregate goals, then more away
 * goals. If all three are level the pair is genuinely inseparable and the
 * caller's tiebreaker (random by default) picks.
 */
final class TiebreakRules
{
    /**
     * Returns the team that should host, given their history.
     *
     * @param  (callable(int, int): int)|null  $whenInseparable  Defaults to a coin flip.
     */
    public static function homeAdvantage(TeamPairTally $tally, ?callable $whenInseparable = null): int
    {
        $a = $tally->teamA;
        $b = $tally->teamB;

        $comparisons = [
            [$tally->winsFor($a), $tally->winsFor($b)],
            [$tally->goalsFor($a), $tally->goalsFor($b)],
            [$tally->awayGoalsFor($a), $tally->awayGoalsFor($b)],
        ];

        foreach ($comparisons as [$valueA, $valueB]) {
            if ($valueA !== $valueB) {
                return $valueA > $valueB ? $a : $b;
            }
        }

        $whenInseparable ??= static fn (int $x, int $y): int => random_int(0, 1) === 1 ? $x : $y;

        return $whenInseparable($a, $b);
    }
}
