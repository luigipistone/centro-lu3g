<?php

namespace App\Http\Controllers;

use App\Services\AiMonitoringAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AiMonitoringMcpController extends Controller
{
    private const VERSIONS = ['2025-03-26', '2025-06-18', '2025-11-25'];

    public function __construct(private AiMonitoringAccess $access) {}

    private function json(array $data, int $status = 200)
    {
        return response()->json($data, $status, AiMonitoringController::headers());
    }

    private function rpc($id, array $result)
    {
        return $this->json(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    private function error($id, int $code, string $message, int $status = 200)
    {
        return $this->json(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $status);
    }

    private function tools(): array
    {
        $modules = ['type' => 'string', 'description' => 'Comma-separated authorized modules'];
        $limit = ['type' => 'integer', 'minimum' => 1, 'maximum' => 100];
        $cursor = ['type' => 'string'];
        $snapshot = ['q' => ['type' => 'string'], 'modules' => $modules, 'limit' => $limit, 'cursor' => $cursor];
        foreach (['parent_client_id','section_id','service_id', 'person', 'period', 'task_id', 'parent_id', 'from', 'to', 'status', 'priority', 'client_id', 'project_id', 'updated_since'] as $field) {
            $snapshot[$field] = ['type' => 'string'];
        }
        foreach (['assigned_to_me', 'followed_by_me', 'recurring'] as $field) {
            $snapshot[$field] = ['type' => 'boolean'];
        }
        $snapshot['period'] = ['type'=>'string', 'enum'=>['active','due'], 'description'=>'Scheduled overlap or due date. Only records already created.'];
        $defs = [
            'centro_monitoring_snapshot' => ['Search by q (name or ID), filter by client_id, project_id, parent_id, task_id or person. Use health for authorized modules. Use next_cursor with unchanged filters. Only stored tasks, never forecasts. Live snapshot only: request modules=closures for company closure days or modules=attendance_reports for attendance and vacation minutes by person (optional person filter). Request separately with from and to YYYY-MM-DD, max 31 days for reports. Closure vacation is included in vacation, never add it twice.', $snapshot, []],
            'centro_monitoring_events' => ['Pass snapshot events_cursor with the same modules, then persist next_cursor even on empty pages. Follow has_more.', ['modules' => $modules, 'limit' => $limit, 'cursor' => $cursor], []],
            'centro_monitoring_health' => ['Read source availability and capture status', ['modules' => $modules], []],
            'centro_monitoring_item' => ['Use entity_type and entity_id as type and id. Follow details.related via snapshot. Client VAT is details.vat_number.', ['type' => ['type' => 'string'], 'id' => ['type' => 'string']], ['type', 'id']],
        ];
        $tools = [];
        foreach ($defs as $name => [$description,$properties,$required]) {
            $tools[] = ['name' => $name, 'description' => $description, 'inputSchema' => ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false]];
        }

        return $tools;
    }

    public function handle(Request $r, MonitoringController $monitoring)
    {
        abort_unless($r->isSecure() || app()->environment('local', 'testing'), 403);
        // No browser cross-origin access. Non-browser MCP clients omit Origin.
        if ($r->headers->has('Origin') && $r->header('Origin') !== $r->getSchemeAndHttpHost()) {
            $this->access->denied(null, 'mcp', 'origin_denied', 403);
            return $this->error(null, -32600, 'Origin not allowed', 403);
        }
        $grant = $this->access->grant($r->bearerToken(), 'access');
        $c = $this->access->grantContext($grant);
        $reason = match (true) {
            ! $grant => 'access_unmatched',
            $grant->expires_at && \Carbon\Carbon::parse($grant->expires_at)->lte(now()) => 'access_expired',
            default => 'access_context',
        };
        if ($c && (json_decode($grant->context, true)['resource'] ?? null) !== route('monitoring.ai.mcp')) {
            $reason = 'access_resource';
            $c = null;
        }
        if (! $c) {
            $this->access->denied($grant, 'mcp', $reason, 401);
            return $this->json(['error' => 'invalid_token'], 401)->header('WWW-Authenticate', 'Bearer resource_metadata="'.route('monitoring.ai.oauth.resource').'", scope="monitoring:read"');
        }
        if ($r->method() !== 'POST') {
            return response('', 405, AiMonitoringController::headers())->header('Allow', 'POST');
        }
        if (! $r->isJson() || strlen($r->getContent()) > 65536) {
            return $this->error(null, -32600, 'Invalid request', 400);
        }
        $body = $r->json()->all();
        $id = $body['id'] ?? null;
        if (($body['jsonrpc'] ?? null) !== '2.0' || ! is_string($body['method'] ?? null) || (! is_null($id) && ! is_int($id) && ! is_string($id))) {
            return $this->error(null, -32600, 'Invalid request', 400);
        }
        $method = $body['method'];
        $params = $body['params'] ?? [];
        if (! is_array($params)) {
            return $this->error($id, -32602, 'Invalid params');
        }
        if ($method !== 'initialize' && $r->header('MCP-Protocol-Version') && ! in_array($r->header('MCP-Protocol-Version'), self::VERSIONS, true)) {
            return $this->error($id, -32600, 'Unsupported protocol version', 400);
        }
        if (! array_key_exists('id', $body)) {
            return response('', 202, AiMonitoringController::headers());
        }
        if ($method === 'initialize') {
            $this->access->log($c, 'mcp', 'initialize', 200);
            $version = $params['protocolVersion'] ?? '';

            return $this->rpc($id, ['protocolVersion' => in_array($version, self::VERSIONS, true) ? $version : self::VERSIONS[array_key_last(self::VERSIONS)], 'capabilities' => ['tools' => (object) []], 'serverInfo' => ['name' => 'Centro AI Monitoring', 'title' => 'Centro AI', 'version' => '1.0.0']]);
        }
        if ($method === 'ping') {
            return $this->rpc($id, []);
        }
        if ($method === 'tools/list') {
            $this->access->log($c, 'mcp', 'tools/list', 200);

            return $this->rpc($id, ['tools' => $this->tools()]);
        }
        if ($method !== 'tools/call') {
            return $this->error($id, -32601, 'Method not found');
        }
        $name = $params['name'] ?? '';
        $args = $params['arguments'] ?? [];
        $tool = collect($this->tools())->firstWhere('name', '===', $name);
        if (! $tool || ! is_array($args) || array_diff(array_keys($args), array_keys($tool['inputSchema']['properties'])) || array_diff($tool['inputSchema']['required'], array_keys($args))) {
            $this->access->denied($grant, 'mcp', 'invalid_arguments', 422);

            return $this->error($id, -32602, $name === 'centro_monitoring_events'
                ? 'Parametri accettati: modules, limit, cursor.'
                : 'Invalid tool arguments');
        }
        foreach ($args as $key => $value) {
            $type = $tool['inputSchema']['properties'][$key]['type'];
            if (($type === 'string' && (! is_string($value) || strlen($value) > 4096)) || ($type === 'integer' && ! is_int($value)) || ($type === 'boolean' && ! is_bool($value))) {
                if ($name === 'centro_monitoring_events') {
                    $this->access->denied($grant, 'mcp', 'events_'.$key.'_type', 422);

                    return $this->error($id, -32602, match ($key) {
                        'cursor' => 'Usa una stringa per cursor o ometti il parametro.',
                        'limit' => 'Usa un limite intero da 1 a 100.',
                        'modules' => 'Usa una stringa per modules, con nomi separati da virgole.',
                    });
                }
                $this->access->denied($grant, 'mcp', 'invalid_arguments', 422);

                return $this->error($id, -32602, 'Invalid tool arguments');
            }
            if (is_bool($value)) {
                $args[$key] = $value ? 1 : 0;
            }
        }
        $operation = substr($name, strlen('centro_monitoring_'));
        // OAuth consent narrows the configured scope. No request-provided identity.
        $context = json_decode($grant->context, true);
        $c->scopes = array_values(array_intersect($c->scopes, $context['scopes'] ?? []));
        $request = clone $r;
        $request->setMethod('GET');
        $request->headers->set('Content-Type', 'application/x-www-form-urlencoded');
        $request->query->replace($args);
        $request->request->replace([]);
        $request->setJson(new InputBag);
        $request->attributes->set('ai_monitoring_context', $c);
        try {
            $response = match ($operation) {
                'snapshot' => $monitoring->snapshot($request),'events' => $monitoring->events($request),'health' => $monitoring->health($request),
                'item' => $monitoring->item($request, (string) $args['type'], (string) $args['id']),
            };
            if (! $this->access->grantContext($this->access->grant($r->bearerToken(), 'access'))) {
                $this->access->denied($grant, 'mcp', 'access_changed', 401);
                return $this->json(['error' => 'invalid_token'], 401)->header('WWW-Authenticate', 'Bearer error="invalid_token"');
            }
            $data = $response->getData(true);
            $this->access->log($c, 'mcp', $operation, $response->getStatusCode());

            return $this->rpc($id, ['content' => [['type' => 'text', 'text' => json_encode($data, JSON_THROW_ON_ERROR)]]]);
        } catch (ValidationException $validation) {
            $status = 422;
        } catch (HttpExceptionInterface $e) {
            $status = $e->getStatusCode();
        } catch (\Throwable) {
            $status = 500;
        }
        $detail = '';
        $reason = $operation;
        if ($operation === 'events') {
            [$reason, $detail] = match (true) {
                $status === 410 => ['events_cursor', 'Riparti da uno snapshot e usa events_cursor con gli stessi moduli nello stesso ordine.'],
                $status === 422 && isset($validation) && $validation->validator->errors()->has('limit') =>
                    ['events_limit', 'Usa un limite intero da 1 a 100.'],
                $status === 422 => ['events_modules', 'Verifica i nomi dei moduli. Separali con virgole senza spazi.'],
                $status === 403 => ['events_forbidden', 'Verifica gli ambiti autorizzati con health.'],
                $status === 503 => ['events_unavailable', 'Registro eventi non disponibile. Riprova più tardi.'],
                default => ['events_failed', ''],
            };
        }
        $this->access->denied($grant, 'mcp', $reason, $status);
        $message = trim("Monitoring request unavailable (HTTP {$status}). {$detail}");

        return $this->rpc($id, ['isError' => true, 'content' => [['type' => 'text', 'text' => $message]]]);
    }
}
