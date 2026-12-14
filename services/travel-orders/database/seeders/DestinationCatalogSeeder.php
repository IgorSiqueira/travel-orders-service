<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;
use SplFileObject;
use TravelOrders\Infrastructure\DestinationCatalog\DestinationModel;

/**
 * Carrega o Catálogo de Destinos a partir do arquivo estático com os municípios do IBGE.
 *
 * O arquivo `database/data/destinations.csv` é versionado e o seed nunca acessa a rede.
 * Ele foi gerado uma única vez a partir da API de localidades do IBGE com:
 *
 *     curl -s https://servicodados.ibge.gov.br/api/v1/localidades/municipios \
 *       | jq -r '["id","name","state"], (sort_by(.id)[]
 *           | [.id, .nome, ."regiao-imediata"."regiao-intermediaria".UF.sigla]) | @csv'
 *
 * Rodar o seed de novo atualiza as linhas existentes, sem duplicar.
 */
class DestinationCatalogSeeder extends Seeder
{
    private const FILE = __DIR__.'/../data/destinations.csv';

    private const CHUNK_SIZE = 1000;

    public function run(): void
    {
        foreach (array_chunk($this->destinations(), self::CHUNK_SIZE) as $chunk) {
            DestinationModel::query()->upsert($chunk, ['id'], ['name', 'state']);
        }
    }

    /**
     * @return list<array{id: int, name: string, state: string}>
     */
    private function destinations(): array
    {
        $file = new SplFileObject(self::FILE);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);

        $destinations = [];

        foreach ($file as $index => $row) {
            if ($index === 0 || ! is_array($row)) {
                continue;
            }

            if (count($row) !== 3) {
                throw new RuntimeException(sprintf('Linha %d do Catálogo de Destinos é inválida.', $index + 1));
            }

            [$id, $name, $state] = $row;

            $destinations[] = ['id' => (int) $id, 'name' => (string) $name, 'state' => (string) $state];
        }

        return $destinations;
    }
}
