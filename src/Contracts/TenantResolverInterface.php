<?php

declare(strict_types=1);

namespace Golo\Contracts;

interface TenantResolverInterface
{
    /**
     * Resolve a tenant/user context array from a route-scoped identifier (e.g. username).
     *
     * @param string|null $identifier
     * @return array|object|null
     */
    public function resolve(?string $identifier): array|object|null;
}
