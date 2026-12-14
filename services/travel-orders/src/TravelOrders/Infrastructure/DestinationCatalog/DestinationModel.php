<?php

namespace TravelOrders\Infrastructure\DestinationCatalog;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use TravelOrders\Application\DestinationCatalog\DestinationView;

/**
 * Persistência de um Destino do Catálogo de Destinos (município do IBGE).
 *
 * Só infraestrutura: fora daqui o Destino circula como DestinationView (ADR 0001).
 *
 * @property int $id Código IBGE do município
 * @property string $name
 * @property string $state UF
 */
#[Table(name: 'destinations', incrementing: false, timestamps: false)]
final class DestinationModel extends Model
{
    /**
     * Chave não incremental não ganha cast automático para inteiro.
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
        ];
    }

    /**
     * Destinos cujo nome contém o texto, ignorando acentos e maiúsculas (pela collation da
     * tabela), com os que começam com o texto primeiro.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function searchByName(Builder $query, string $text): void
    {
        $query->nameContains($text)
            ->orderByRaw('name like ? desc', [self::escapeLike($text).'%'])
            ->orderBy('name')
            ->orderBy('state');
    }

    /**
     * Destinos cujo nome contém o texto, ignorando acentos e maiúsculas (pela collation da
     * tabela). Os curingas do LIKE (`%` e `_`) digitados são tratados como texto comum.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function nameContains(Builder $query, string $text): void
    {
        $query->where('name', 'like', '%'.self::escapeLike($text).'%');
    }

    private static function escapeLike(string $text): string
    {
        return addcslashes($text, '\\%_');
    }

    public function toView(): DestinationView
    {
        return new DestinationView($this->id, $this->name, $this->state);
    }
}
