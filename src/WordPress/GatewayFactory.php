<?php

declare(strict_types=1);

namespace Alef\IdLogin\WordPress;

interface GatewayFactory
{
    public function create(StateStore $stateStore): IdentityGateway;
}
