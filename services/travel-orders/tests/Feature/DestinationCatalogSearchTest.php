<?php

namespace Tests\Feature;

use Database\Seeders\DestinationCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;

class DestinationCatalogSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seed a cada teste: o $seed do RefreshDatabase só roda na primeira migração do
        // processo, e a busca dependeria da ordem em que as classes de teste rodam.
        $this->seed(DestinationCatalogSeeder::class);

        // A busca é rota de /api/v1: exige token de acesso, aqui de um Solicitante.
        $this->withToken(FakeKeycloak::fake()->requesterToken());
    }

    public function test_search_requires_access_token(): void
    {
        $response = $this->withoutToken()->getJson('/api/v1/destinations?q=sao paulo');

        $this->assertProblem($response, 401, 'Não autenticado', 'É preciso enviar um token de acesso válido.');
    }

    public function test_search_without_accents_finds_destination_with_accents(): void
    {
        $response = $this->getJson('/api/v1/destinations?q=sao paulo');

        $response->assertOk()
            ->assertJsonFragment([
                'id' => 3550308,
                'name' => 'São Paulo',
                'state' => 'SP',
                'label' => 'São Paulo - SP',
            ]);
        $this->assertStringContainsString('"label":"São Paulo - SP"', (string) $response->getContent());
    }

    public function test_search_with_accents_and_uppercase_finds_destination(): void
    {
        $labels = $this->search('SÃO PAULO')->pluck('label');

        $this->assertContains('São Paulo - SP', $labels);
    }

    public function test_search_matches_text_anywhere_in_the_name(): void
    {
        $labels = $this->search('lavras')->pluck('label');

        $this->assertContains('Lavras - MG', $labels);
        $this->assertContains('Lavras da Mangabeira - CE', $labels);
        $this->assertContains('Lavras do Sul - RS', $labels);
    }

    public function test_homonymous_destinations_are_told_apart_by_state(): void
    {
        $homonyms = $this->search('bom jesus')->where('name', 'Bom Jesus');

        $this->assertEqualsCanonicalizing(
            ['Bom Jesus - PB', 'Bom Jesus - PI', 'Bom Jesus - RN', 'Bom Jesus - RS', 'Bom Jesus - SC'],
            $homonyms->pluck('label')->all(),
        );
        $this->assertCount(5, $homonyms->pluck('id')->unique());
    }

    public function test_search_returns_at_most_twenty_destinations(): void
    {
        $this->assertCount(20, $this->search('santa'));
    }

    public function test_destinations_starting_with_the_text_come_first(): void
    {
        $names = $this->search('campo')->pluck('name');

        $this->assertCount(20, $names);
        $names->each(fn (string $name) => $this->assertStringStartsWith('Campo', $name));
    }

    public function test_search_without_matches_returns_empty_list(): void
    {
        $this->assertEmpty($this->search('xyzw'));
    }

    public function test_like_wildcards_in_the_text_are_searched_literally(): void
    {
        $this->assertEmpty($this->search('%_'));
    }

    public function test_search_with_less_than_two_characters_returns_validation_problem(): void
    {
        $response = $this->getJson('/api/v1/destinations?q=s');

        $this->assertValidationProblem($response, 'q', 'O campo texto da busca deve ter no mínimo 2 caracteres.');
    }

    public function test_search_ignores_surrounding_spaces_when_counting_characters(): void
    {
        $response = $this->getJson('/api/v1/destinations?q='.urlencode(' s '));

        $this->assertValidationProblem($response, 'q', 'O campo texto da busca deve ter no mínimo 2 caracteres.');
    }

    public function test_search_without_text_returns_validation_problem(): void
    {
        $response = $this->getJson('/api/v1/destinations');

        $this->assertValidationProblem($response, 'q', 'O campo texto da busca é obrigatório.');
    }

    /**
     * Faz a busca e devolve os Destinos encontrados.
     *
     * @return Collection<int, array{id: int, name: string, state: string, label: string}>
     */
    private function search(string $text): Collection
    {
        /** @var list<array{id: int, name: string, state: string, label: string}> $destinations */
        $destinations = $this->getJson('/api/v1/destinations?q='.urlencode($text))->assertOk()->json('data');

        return collect($destinations);
    }

    /**
     * Verifica o Problem Details de validação com o erro de um único campo.
     *
     * @param  TestResponse<Response>  $response
     */
    private function assertValidationProblem(TestResponse $response, string $field, string $message): void
    {
        $this->assertProblem($response, 422, 'Dados inválidos', 'Um ou mais campos são inválidos.', [
            'errors' => [$field => [$message]],
        ]);
    }
}
