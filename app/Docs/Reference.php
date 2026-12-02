<?php

namespace App\Docs;

use App\Http\Api\OpenApi\Spec;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * The API reference pages, made from the same description as openapi.json (App\Http\Api\OpenApi) and from the routes themselves,
 * so a new endpoint appears here by itself and its limit and permission are the ones really applied.
 */
final class Reference
{
    private const PERMISSIONS = [
        'can:manage' => 'Account owners and admins only',
        'can:act' => 'Members and above',
        'can:own' => 'The account owner only',
        'can:review' => 'Managers, admins and the account owner',
        'can:export' => 'Managers, admins and the account owner',
    ];

    private array $spec;

    public function __construct(private readonly string $site, bool $operator)
    {
        $this->spec = Spec::forAudience($site, $operator);
    }

    /** @return array<string, array{slug:string, name:string, description:string, operations:list<array>}> keyed by slug */
    public function groups(): array
    {
        $groups = [];
        foreach ($this->spec['tags'] as $tag) {
            $groups[Str::slug($tag['name'])] = ['slug' => Str::slug($tag['name']), 'name' => $tag['name'], 'description' => $tag['description'], 'operations' => []];
        }
        foreach ($this->spec['paths'] as $path => $methods) {
            foreach ($methods as $method => $op) {
                $slug = Str::slug($op['tags'][0]);
                $groups[$slug]['operations'][] = [
                    'method' => strtoupper($method), 'path' => $path, 'summary' => $op['summary'], 'description' => $op['description'] ?? null,
                    'id' => Str::slug($method.' '.str_replace(['/', '{', '}'], [' ', '', ''], $path)), 'raw' => $op,
                ];
            }
        }

        return array_filter($groups, fn (array $g) => $g['operations'] !== []);
    }

    /** One group with everything its page shows for each operation. */
    public function group(string $slug): ?array
    {
        $group = $this->groups()[$slug] ?? null;
        if (! $group) {
            return null;
        }
        $routes = $this->routeRules();
        $group['operations'] = array_map(function (array $o) use ($routes) {
            $op = $o['raw'];
            $params = fn (string $in) => array_values(array_map(fn (array $p) => $this->field($p['name'], $p['schema'], $p['description'] ?? null, $p['required'] ?? false),
                array_filter($op['parameters'] ?? [], fn (array $p) => $p['in'] === $in)));
            $schema = $op['requestBody']['content']['application/json']['schema'] ?? null;
            $body = [];
            foreach ($schema['properties'] ?? [] as $name => $def) {
                $body[] = $this->field($name, $def, $def['description'] ?? null, in_array($name, $schema['required'] ?? [], true));
            }
            $success = (string) array_key_first($op['responses']);
            foreach (array_keys($op['responses']) as $code) {
                if ((int) $code < 300) {
                    $success = (string) $code;
                }
            }
            $errors = [];
            foreach ($op['responses'] as $code => $answer) {
                if ((int) $code >= 400) {
                    $errors[(string) $code] = $answer['description'];
                }
            }
            $rule = $routes[$o['method'].' '.$o['path']] ?? ['limit' => null, 'permission' => null];
            $platform = str_starts_with($o['path'], '/admin/');

            return $o + [
                'token' => $platform ? 'Super admin token'.($o['method'] === 'GET' ? '' : ' that may change things') : ($o['method'] === 'GET' ? 'Any token' : 'Read and change token'),
                'permission' => $rule['permission'], 'limit' => $rule['limit'],
                'path_params' => $params('path'), 'query_params' => $params('query'), 'body_params' => $body,
                'examples' => $this->requests($o['method'], $o['path'], $schema),
                'status' => $success,
                'response' => $this->json($this->sample('', $op['responses'][$success]['content']['application/json']['schema'] ?? ['type' => 'object'])),
                'errors' => $errors,
            ];
        }, $group['operations']);

        return $group;
    }

    /** The same page as plain Markdown, for "Copy page". */
    public function markdown(array $group): string
    {
        $out = "# {$group['name']}\n\n{$group['description']}\n\nBase URL: {$this->site}/api/v1\n";
        foreach ($group['operations'] as $o) {
            $out .= "\n## {$o['summary']}\n\n`{$o['method']} {$o['path']}`\n\n".($o['description'] ? $o['description']."\n\n" : '');
            foreach (['path_params' => 'Path', 'query_params' => 'Query', 'body_params' => 'Body'] as $key => $label) {
                if ($o[$key]) {
                    $out .= "{$label} fields:\n\n";
                    foreach ($o[$key] as $f) {
                        $out .= "- `{$f['name']}` ({$f['type']}".($f['required'] ? ', required' : '').')'.($f['text'] ? ": {$f['text']}" : '').($f['enum'] ? ' One of: '.implode(', ', $f['enum']).'.' : '')."\n";
                    }
                    $out .= "\n";
                }
            }
            $out .= "```bash\n{$o['examples']['cURL']}\n```\n\nAnswer {$o['status']}:\n\n```json\n{$o['response']}\n```\n";
        }

        return $out;
    }

    private function field(string $name, array $schema, ?string $text, bool $required): array
    {
        $type = isset($schema['$ref']) ? 'object' : ($schema['type'] ?? 'string');
        if (($schema['format'] ?? null) !== null) {
            $type = $schema['format'] === 'date' ? 'date' : 'datetime';
        }
        if ($type === 'array') {
            $type = 'array of '.($schema['items']['type'] ?? 'object').'s';
        }

        return ['name' => $name, 'type' => $type, 'text' => $text, 'required' => $required, 'enum' => $schema['enum'] ?? [], 'nullable' => $schema['nullable'] ?? false];
    }

    /** @return array<string, string> language => code */
    private function requests(string $method, string $path, ?array $schema): array
    {
        $url = $this->site.'/api/v1'.preg_replace_callback('/\{(\w+)\}/', fn (array $m) => strtoupper(Str::snake($m[1])).'_ID', $path);
        $body = [];
        $wanted = $schema['required'] ?? [];
        // "Email or phone" rules and the like are not in the schema, so a lead or contact example carries an email too.
        if (isset($schema['properties']['email']) && ! in_array('email', $wanted, true)) {
            $wanted[] = 'email';
        }
        if ($schema && $wanted === []) {
            $wanted = array_slice(array_keys($schema['properties']), 0, 2);
        }
        foreach ($wanted as $name) {
            if (isset($schema['properties'][$name])) {
                // "custom" is keyed by your own field ids, which the schema cannot name.
                $body[$name] = $name === 'custom' ? ['1' => 'Boiler repair'] : $this->sample($name, $schema['properties'][$name]);
            }
        }
        $payload = $body ? json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null;

        $curl = 'curl'.($method === 'GET' ? '' : " -X {$method}")." \"{$url}\" \\\n  -H \"Authorization: Bearer \$HIZFLOW_TOKEN\"";
        if ($payload) {
            $curl .= " \\\n  -H \"Content-Type: application/json\" \\\n  -d '".str_replace("'", "'\\''", $payload)."'";
        }

        $js = "const response = await fetch('{$url}', {\n".($method === 'GET' ? '' : "  method: '{$method}',\n")
            ."  headers: {\n    Authorization: `Bearer \${process.env.HIZFLOW_TOKEN}`,\n".($payload ? "    'Content-Type': 'application/json',\n" : '')."  },\n"
            .($payload ? "  body: JSON.stringify({$payload}),\n" : '')."});\nconst result = await response.json();";

        $verb = strtolower($method);
        $phpBody = '';
        if ($body) {
            $pairs = [];
            foreach ($body as $name => $value) {
                $pairs[] = "    '{$name}' => ".$this->php($value).',';
            }
            $phpBody = ", [\n".implode("\n", $pairs)."\n]";
        }
        $php = "\$response = Http::withToken(env('HIZFLOW_TOKEN'))\n    ->acceptJson()\n    ->{$verb}('{$url}'{$phpBody});\n\n\$result = \$response->json();";

        $pyBody = $payload ? ",\n    json=".strtr(json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), [':true' => ':True', ':false' => ':False', ':null' => ':None']) : '';
        $python = "import os\nimport requests\n\nresponse = requests.{$verb}(\n    \"{$url}\",\n    headers={\"Authorization\": f\"Bearer {os.environ['HIZFLOW_TOKEN']}\"}{$pyBody},\n    timeout=30,\n)\nresult = response.json()";

        return ['cURL' => $curl, 'JavaScript' => $js, 'PHP' => $php, 'Python' => $python];
    }

    private function php(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            is_int($value), is_float($value) => (string) $value,
            is_object($value) => '[]',
            is_array($value) => '['.implode(', ', array_map(fn ($k, $v) => (array_is_list($value) ? '' : "'{$k}' => ").$this->php($v), array_keys($value), $value)).']',
            default => "'".addslashes((string) $value)."'",
        };
    }

    /** A believable made-up value for a field, from its schema and its name. */
    private function sample(string $name, array $schema, int $depth = 0): mixed
    {
        if (isset($schema['$ref'])) {
            $ref = basename($schema['$ref']);

            return $depth > 3 ? new \stdClass : $this->sample($name, $this->spec['components']['schemas'][$ref] ?? ['type' => 'object'], $depth + 1);
        }
        if (! empty($schema['enum'])) {
            return $schema['enum'][0];
        }
        $type = $schema['type'] ?? 'string';
        if ($type === 'object') {
            if (empty($schema['properties'])) {
                return new \stdClass;
            }
            $out = [];
            foreach ($schema['properties'] as $key => $def) {
                $out[$key] = $this->sample($key, $def, $depth + 1);
            }

            return $out;
        }
        if ($type === 'array') {
            return [$this->sample($name, $schema['items'] ?? ['type' => 'string'], $depth + 1)];
        }
        if ($type === 'boolean') {
            return true;
        }
        if ($type === 'integer' || $type === 'number') {
            return match (true) {
                in_array($name, ['page', 'last_page'], true) => 1,
                $name === 'per_page' => 25,
                $name === 'total' => 1,
                $name === 'score' => 82,
                $name === 'minutes' => 30,
                $name === 'days' => 30,
                default => 1,
            };
        }
        if (($schema['format'] ?? null) === 'date-time') {
            return '2026-12-04T10:00:00Z';
        }
        if (($schema['format'] ?? null) === 'date') {
            return '2026-12-04';
        }

        return match (true) {
            $name === 'id' || Str::endsWith($name, '_id') => '9b2f6a1e-4c3d-4f5a-8b7e-2d1c0a9f8e76',
            Str::contains($name, 'email') => 'amelia@example.com',
            Str::contains($name, 'phone') => '+447700900123',
            $name === 'first_name' => 'Amelia',
            $name === 'last_name' => 'Brooks',
            $name === 'name' => 'Amelia Brooks',
            $name === 'company' => 'Brooks & Co',
            $name === 'country' => 'GB',
            $name === 'title' => 'First consultation',
            $name === 'subject' => 'Your enquiry',
            in_array($name, ['message', 'body', 'note', 'notes'], true) => 'Could you send a quote this week?',
            $name === 'reason' => 'Asked for a call back',
            Str::contains($name, ['url', 'website', 'domain']) => 'https://example.com',
            default => 'string',
        };
    }

    private function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /** What each API route really applies: its own request limit and the permission it asks for. */
    private function routeRules(): array
    {
        $rules = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'api.')) {
                continue;
            }
            $path = preg_replace('/\{(\w+):\w+\}/', '{$1}', '/'.substr($route->uri(), strlen('api/v1/')));
            $limit = null;
            $permission = null;
            foreach ($route->gatherMiddleware() as $middleware) {
                if (! is_string($middleware)) {
                    continue;
                }
                if (preg_match('/^throttle:(\d+),1$/', $middleware, $m)) {
                    $limit = (int) $m[1];
                }
                $permission = self::PERMISSIONS[$middleware] ?? $permission;
            }
            foreach ($route->methods() as $method) {
                $rules[$method.' '.$path] = ['limit' => $limit, 'permission' => $permission];
            }
        }

        return $rules;
    }
}
