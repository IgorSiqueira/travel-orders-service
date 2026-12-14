<?php

namespace Tests\Feature;

use App\Auth\AuthenticatedUser;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FakeKeycloak;
use Tests\TestCase;
use TravelOrders\Application\Identity\CurrentPerson;

class AuthenticationTest extends TestCase
{
    private const PROTECTED_ROUTE = '/api/v1/quem-sou-eu';

    private FakeKeycloak $keycloak;

    protected function setUp(): void
    {
        parent::setUp();

        $this->keycloak = FakeKeycloak::fake();

        // Rota de teste dentro do grupo da API versionada, como as rotas de routes/api.php.
        Route::middleware('api')->get(self::PROTECTED_ROUTE, function (CurrentPerson $currentPerson): array {
            $person = $currentPerson->get();

            return [
                'id' => $person->id,
                'name' => $person->name,
                'email' => $person->email,
                'is_administrator' => $person->isAdministrator,
            ];
        });
        Route::middleware('api')->get('/api/v1/usuario-do-guard', fn (Request $request) => [
            'class' => $request->user() instanceof AuthenticatedUser ? AuthenticatedUser::class : null,
            'auth_id' => Auth::id(),
        ]);
    }

    public function test_request_without_token_is_unauthorized(): void
    {
        $response = $this->getJson(self::PROTECTED_ROUTE);

        $this->assertUnauthorized($response);
    }

    public function test_request_without_token_and_without_json_accept_header_is_unauthorized(): void
    {
        $response = $this->get(self::PROTECTED_ROUTE);

        $this->assertUnauthorized($response);
    }

    public function test_authenticated_person_is_the_laravel_authenticated_user(): void
    {
        $response = $this->withToken($this->keycloak->requesterToken())->getJson('/api/v1/usuario-do-guard');

        $response->assertOk()->assertExactJson([
            'class' => AuthenticatedUser::class,
            'auth_id' => 'a1b2c3d4-0000-4000-8000-000000000001',
        ]);
    }

    public function test_each_request_is_authenticated_by_its_own_token(): void
    {
        $this->withToken($this->keycloak->requesterToken())->getJson(self::PROTECTED_ROUTE)->assertJsonPath('is_administrator', false);
        $this->withToken($this->keycloak->administratorToken())->getJson(self::PROTECTED_ROUTE)->assertJsonPath('is_administrator', true);

        $this->assertUnauthorized($this->withoutToken()->getJson(self::PROTECTED_ROUTE));
    }

    public function test_current_person_outside_an_authenticated_route_is_unauthorized(): void
    {
        Route::get('/fora-da-api', fn (CurrentPerson $currentPerson) => ['id' => $currentPerson->get()->id]);

        $this->assertUnauthorized($this->getJson('/fora-da-api'));
    }

    public function test_valid_requester_token_exposes_the_authenticated_person(): void
    {
        $response = $this->withToken($this->keycloak->requesterToken())->getJson(self::PROTECTED_ROUTE);

        $response->assertOk()->assertExactJson([
            'id' => 'a1b2c3d4-0000-4000-8000-000000000001',
            'name' => 'Bruno Costa',
            'email' => 'bruno.costa@example.com',
            'is_administrator' => false,
        ]);
    }

    public function test_token_with_travel_admin_realm_role_identifies_an_administrator(): void
    {
        $response = $this->withToken($this->keycloak->administratorToken())->getJson(self::PROTECTED_ROUTE);

        $response->assertOk()->assertExactJson([
            'id' => 'a1b2c3d4-0000-4000-8000-0000000000ad',
            'name' => 'Ana Lima',
            'email' => 'ana.lima@example.com',
            'is_administrator' => true,
        ]);
    }

    public function test_token_with_audience_as_single_string_is_accepted(): void
    {
        $token = $this->keycloak->requesterToken(['aud' => 'travel-orders-api']);

        $this->withToken($token)->getJson(self::PROTECTED_ROUTE)->assertOk();
    }

    /**
     * @return iterable<string, array{0: array<string, mixed>}>
     */
    public static function invalidClaims(): iterable
    {
        yield 'expirado' => [['exp' => now()->subMinute()->getTimestamp()]];
        yield 'emitido no futuro' => [['iat' => now()->addMinutes(5)->getTimestamp()]];
        yield 'sem expiração' => [['exp' => null]];
        yield 'iss de outro realm' => [['iss' => 'http://localhost:8180/realms/outro-realm']];
        yield 'iss pela URL interna' => [['iss' => 'http://keycloak:8080/realms/travel-orders']];
        yield 'sem iss' => [['iss' => null]];
        yield 'audiência de outro client' => [['aud' => ['account']]];
        yield 'sem audiência' => [['aud' => null]];
        yield 'token de identidade em vez de acesso' => [['typ' => 'ID']];
        yield 'sem sub' => [['sub' => null]];
        yield 'sem nome' => [['name' => null]];
        yield 'sem e-mail' => [['email' => null]];
        yield 'e-mail vazio' => [['email' => '']];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    #[DataProvider('invalidClaims')]
    public function test_token_with_invalid_claims_is_unauthorized(array $claims): void
    {
        $response = $this->withToken($this->keycloak->requesterToken($claims))->getJson(self::PROTECTED_ROUTE);

        $this->assertUnauthorized($response);
    }

    public function test_token_signed_by_a_key_outside_the_realm_is_unauthorized(): void
    {
        // Mesmo kid publicado no JWKS, mas assinado por outra chave privada.
        $forged = $this->keycloak->requesterToken(kid: 'chave-falsa');
        [$header, $payload, $signature] = explode('.', $forged);
        $header = JWT::urlsafeB64Encode((string) json_encode(['typ' => 'JWT', 'alg' => 'RS256', 'kid' => 'chave-1']));

        $response = $this->withToken("{$header}.{$payload}.{$signature}")->getJson(self::PROTECTED_ROUTE);

        $this->assertUnauthorized($response);
    }

    public function test_token_with_kid_unknown_to_the_realm_is_unauthorized(): void
    {
        $response = $this->withToken($this->keycloak->requesterToken(kid: 'chave-desconhecida'))->getJson(self::PROTECTED_ROUTE);

        $this->assertUnauthorized($response);
    }

    public function test_token_signed_with_hmac_using_the_public_key_is_unauthorized(): void
    {
        // Ataque clássico de confusão de algoritmo: HS256 com a chave pública como segredo.
        $payload = [...$this->keycloak->accessTokenClaims(), 'sub' => 'invasor', 'name' => 'Invasor', 'email' => 'x@example.com'];
        $token = JWT::encode($payload, FakeKeycloak::publicKeyPem('chave-1'), 'HS256', 'chave-1');

        $this->assertUnauthorized($this->withToken($token)->getJson(self::PROTECTED_ROUTE));
    }

    public function test_unsigned_token_is_unauthorized(): void
    {
        $header = JWT::urlsafeB64Encode('{"alg":"none","typ":"JWT","kid":"chave-1"}');
        $payload = explode('.', $this->keycloak->requesterToken())[1];

        $this->assertUnauthorized($this->withToken("{$header}.{$payload}.")->getJson(self::PROTECTED_ROUTE));
    }

    public function test_malformed_token_is_unauthorized(): void
    {
        $this->assertUnauthorized($this->withToken('isto-nao-e-um-jwt')->getJson(self::PROTECTED_ROUTE));
        $this->assertUnauthorized($this->withToken('%%%.###.@@@')->getJson(self::PROTECTED_ROUTE));
    }

    public function test_credentials_other_than_bearer_token_are_unauthorized(): void
    {
        $response = $this->withHeader('Authorization', 'Basic '.base64_encode('administrador:senha'))->getJson(self::PROTECTED_ROUTE);

        $this->assertUnauthorized($response);
    }

    public function test_realm_keys_are_cached_between_requests(): void
    {
        $this->withToken($this->keycloak->requesterToken())->getJson(self::PROTECTED_ROUTE)->assertOk();
        $this->withToken($this->keycloak->administratorToken())->getJson(self::PROTECTED_ROUTE)->assertOk();

        $this->assertSame(1, $this->keycloak->jwksRequestCount());
    }

    public function test_token_signed_with_a_rotated_key_is_accepted_after_refreshing_the_realm_keys(): void
    {
        $this->withToken($this->keycloak->requesterToken())->getJson(self::PROTECTED_ROUTE)->assertOk();

        $this->keycloak->rotateTo('chave-2');
        $response = $this->withToken($this->keycloak->requesterToken(kid: 'chave-2'))->getJson(self::PROTECTED_ROUTE);

        $response->assertOk();
        $this->assertSame(2, $this->keycloak->jwksRequestCount());
    }

    public function test_unknown_kids_do_not_refresh_the_realm_keys_on_every_request(): void
    {
        $this->withToken($this->keycloak->requesterToken())->getJson(self::PROTECTED_ROUTE)->assertOk();

        foreach (['kid-a', 'kid-b', 'kid-c'] as $kid) {
            $this->withToken($this->keycloak->requesterToken(kid: $kid))->getJson(self::PROTECTED_ROUTE)->assertUnauthorized();
        }

        $this->assertSame(2, $this->keycloak->jwksRequestCount());
    }

    public function test_request_is_service_unavailable_while_keycloak_is_down(): void
    {
        $this->keycloak->goOffline();

        $response = $this->withToken($this->keycloak->requesterToken())->getJson(self::PROTECTED_ROUTE);

        $this->assertProblem($response, 503, 'Serviço indisponível', 'O serviço de autenticação está temporariamente indisponível.');
    }

    public function test_token_with_unknown_kid_is_unauthorized_even_if_keycloak_goes_down(): void
    {
        $this->withToken($this->keycloak->requesterToken())->getJson(self::PROTECTED_ROUTE)->assertOk();
        $this->keycloak->goOffline();

        $response = $this->withToken($this->keycloak->requesterToken(kid: 'kid-inventado'))->getJson(self::PROTECTED_ROUTE);

        $this->assertUnauthorized($response);
    }

    public function test_health_check_stays_public(): void
    {
        $this->getJson('/health')->assertOk();
    }
}
