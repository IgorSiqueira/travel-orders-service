<?php

namespace Tests\Support;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\ValidationResult;
use Opis\JsonSchema\Validator;
use stdClass;

/**
 * Verificações contra o contrato do evento de Decisão: o JSON Schema versionado em
 * contracts/events, o mesmo que o serviço de Notificações usa nos testes dele (ADR 0002).
 */
trait DecisionEventContract
{
    private const DECISION_EVENT_SCHEMA_ID = 'https://github.com/IgorSiqueira/travel-orders-service/blob/main/contracts/events/travel-order-decision.v1.schema.json';

    protected function assertFollowsDecisionEventSchema(string $json): void
    {
        $error = $this->validateDecisionEvent(json_decode($json, flags: JSON_THROW_ON_ERROR))->error();

        $this->assertNull($error, $error === null ? '' : json_encode(
            (new ErrorFormatter)->format($error),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        ).PHP_EOL.$json);
    }

    protected function validateDecisionEvent(mixed $event): ValidationResult
    {
        $validator = new Validator;
        $validator->resolver()?->registerFile(self::DECISION_EVENT_SCHEMA_ID, $this->decisionEventSchemaPath());

        return $validator->validate($event, self::DECISION_EVENT_SCHEMA_ID);
    }

    /**
     * @return stdClass&object{examples: list<stdClass>}
     */
    protected function decisionEventSchema(): stdClass
    {
        /** @var stdClass&object{examples: list<stdClass>} $schema */
        $schema = json_decode((string) file_get_contents($this->decisionEventSchemaPath()), flags: JSON_THROW_ON_ERROR);

        return $schema;
    }

    /**
     * O contrato fica na raiz do repositório, fora do serviço; no container do compose ele é
     * montado à parte e CONTRACTS_PATH diz onde.
     */
    private function decisionEventSchemaPath(): string
    {
        $contracts = getenv('CONTRACTS_PATH') ?: base_path('../../contracts');

        return $contracts.'/events/travel-order-decision.v1.schema.json';
    }
}
