<?php
declare(strict_types=1);

namespace MonkeysLegion\Live\Contracts;

use Psr\Http\Message\ServerRequestInterface;

interface ActionAuthorizer
{
    /** Decide using the current request's trusted identity, not client-supplied component state. */
    public function allows(ServerRequestInterface $request, string $permission): bool;
}
