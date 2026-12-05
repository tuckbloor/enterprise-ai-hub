<?php

namespace App\Mcp\Servers;

use App\Mcp\Tools\QueryDepartmentRecords;
use App\Mcp\Tools\QueryJobRecords;
use App\Mcp\Tools\QueryProductionJobs;
use App\Mcp\Tools\QueryPurchaseOrders;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('Enterprise AI Hub')]
#[Version('1.0.0')]
#[Instructions('Use the read-only tools for factory questions and job investigations. Cite record codes and distinguish order value from payments.')]
class FactoryServer extends Server
{
    protected array $tools = [QueryPurchaseOrders::class, QueryJobRecords::class, QueryDepartmentRecords::class, QueryProductionJobs::class];
}
