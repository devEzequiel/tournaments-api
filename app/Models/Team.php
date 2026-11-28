<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model que representa um time no sistema.
 *
 * Um time pode ter múltiplos jogadores e participar de diversas partidas.
 * As cores são usadas para identificação visual no frontend.
 *
 * @property int $id Identificador único do time
 * @property string $name Nome do time
 * @property string|null $first_color Cor primária do time (hex)
 * @property string|null $second_color Cor secundária do time (hex)
 * @property Carbon $created_at Data de criação
 * @property Carbon $updated_at Data de atualização
 */
class Team extends BaseModel
{
    protected $fillable = [
        'name',
        'first_color',
        'second_color',
    ];

    /**
     * Retorna todos os jogadores que pertencem a este time.
     *
     * Relacionamento many-to-many através da tabela pivot 'team_player'.
     *
     * @return BelongsToMany Relacionamento com os jogadores
     */
    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class,
            'team_player', 'team_id',
            'player_id', 'id', 'id');
    }

    /**
     * Retorna todas as partidas em que o time participa.
     *
     * @return HasMany Relacionamento com as partidas
     */
    public function fixtures(): HasMany
    {
        return $this->hasMany(Fixture::class);
    }
}
