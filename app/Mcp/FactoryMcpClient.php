<?php

namespace App\Mcp;

use App\Mcp\Servers\FactoryServer;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Transport\HttpTransport;

class FactoryMcpClient
{
    /**
     * @param  array<string, string|list<string>>  $arguments
     * @return array<string, mixed>|null
     */
    public function call(string $tool, array $arguments): ?array
    {
        $request = Request::create('/mcp/factory', 'POST', server: ['HTTP_ACCEPT' => 'application/json'], content: json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/call',
            'params' => ['name' => $tool, 'arguments' => $arguments],
        ], JSON_THROW_ON_ERROR));

        $transport = new HttpTransport($request);
        (new FactoryServer($transport))->start();

        $reply = json_decode((string) $transport->run()->getContent(), associative: true, flags: JSON_THROW_ON_ERROR);
        $result = $reply['result'] ?? [];

        return ! ($result['isError'] ?? false) && is_array($result['structuredContent'] ?? null)
            ? $result['structuredContent']
            : null;
    }
}
