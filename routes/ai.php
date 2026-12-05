<?php

use App\Mcp\Servers\FactoryServer;
use Laravel\Mcp\Facades\Mcp;

Mcp::web('/mcp/factory', FactoryServer::class)
    ->middleware(['web', 'auth', 'verified', 'throttle:30,1'])
    ->name('mcp.factory');
