<?php

namespace App\Support\Exceptions;

use RuntimeException;

/**
 * A requested record does not exist. Rendered as a 404 with the given message,
 * which is safe to show the user.
 */
class RecordNotFound extends RuntimeException
{
    public static function team(int|string $id): self
    {
        return new self("Time {$id} não encontrado.");
    }

    public static function player(int|string $id): self
    {
        return new self("Jogador {$id} não encontrado.");
    }

    public static function championship(int|string $id): self
    {
        return new self("Campeonato {$id} não encontrado.");
    }

    public static function fixture(int|string $id): self
    {
        return new self("Confronto {$id} não encontrado.");
    }
}
