<?php

namespace Tests\Concerns;

use Spectator\Spectator;

/**
 * Trait réutilisable pour activer la validation Spectator contre openapi.yml.
 *
 * Appeler $this->useOpenApiContract() dans setUp() dès que openapi.yml est présent.
 */
trait ValidatesOpenApi
{
    protected function useOpenApiContract(string $spec = 'openapi.yml'): void
    {
        Spectator::using($spec);
    }
}
