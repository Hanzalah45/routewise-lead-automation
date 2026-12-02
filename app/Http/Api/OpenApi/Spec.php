<?php

namespace App\Http\Api\OpenApi;

/**
 * The OpenAPI description of the REST API, built from the files in parts/. Each part returns
 *   ['tags' => [name => description], 'schemas' => [Name => [field => type]], 'paths' => ['/leads/{lead}' => ['get' => [...]]]]
 * and each operation is written short:
 *   'summary', 'tag', 'description'?, 'query'? => [name => type or [type, description, enum]], 'body'? => [name => type or [type, description, enum]],
 *   'required'? => [names in the body], 'returns' => 'Lead' | 'list:Lead' (a page) | 'all:Lead' (not paged) | 'created:Lead' | 'ok' | 'object'
 * Types: string, integer, number, boolean, datetime, date, object, array:string, array:object, or a schema name; a trailing "?" means it may be null.
 * A test (ApiSpecTest) fails when a route and this description disagree.
 */
final class Spec
{
    public static function build(string $serverUrl): array
    {
        $tags = [];
        $schemas = [];
        $paths = [];
        foreach (glob(__DIR__.'/parts/*.php') as $file) {
            $part = require $file;
            $tags += $part['tags'] ?? [];
            foreach ($part['schemas'] ?? [] as $name => $fields) {
                $schemas[$name] = self::object($fields);
            }
            foreach ($part['paths'] ?? [] as $path => $methods) {
                foreach ($methods as $method => $op) {
                    $paths[$path][$method] = self::operation($path, $method, $op);
                }
            }
        }
        $schemas['Error'] = ['type' => 'object', 'properties' => ['error' => ['type' => 'object', 'properties' => [
            'code' => ['type' => 'string', 'example' => 'validation_failed'], 'message' => ['type' => 'string'],
            'fields' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
        ]]]];
        $schemas['Page'] = ['type' => 'object', 'properties' => ['page' => ['type' => 'integer'], 'per_page' => ['type' => 'integer'], 'total' => ['type' => 'integer'], 'last_page' => ['type' => 'integer']]];
        ksort($schemas);

        return [
            'openapi' => '3.0.3',
            'info' => [
                'title' => config('app.name').' API',
                'version' => '1.0.0',
                'description' => "REST API for your workspace: leads, follow-ups, meetings, CRM records, settings and reports.\n\n"
                    ."**Authentication.** Every request needs `Authorization: Bearer hz_...`. Make a token under *Settings > API tokens* (owners and admins). "
                    ."A token acts as the person who made it and never does more than their role. Super admin endpoints need a super admin token.\n\n"
                    ."**Limits.** 120 requests a minute per token. **Errors** always look like `{\"error\": {\"code\", \"message\", \"fields\"}}`.\n\n"
                    ."Use the **Authorize** button above, then *Try it out* on any endpoint: it calls this server for real.",
            ],
            'servers' => [['url' => rtrim($serverUrl, '/').'/api/v1', 'description' => 'This server']],
            'security' => [['bearerAuth' => []]],
            'tags' => array_map(fn ($name, $text) => ['name' => $name, 'description' => $text], array_keys($tags), array_values($tags)),
            'paths' => $paths,
            'components' => ['securitySchemes' => ['bearerAuth' => ['type' => 'http', 'scheme' => 'bearer', 'description' => 'An API token: hz_...']], 'schemas' => $schemas],
        ];
    }

    /** The operator's endpoints are listed only for a signed-in super admin; the public reference is the one customers need. */
    public static function forAudience(string $serverUrl, bool $operator): array
    {
        $spec = self::build($serverUrl);
        if (! $operator) {
            $spec['paths'] = array_filter($spec['paths'], fn (string $path) => ! str_starts_with($path, '/admin/'), ARRAY_FILTER_USE_KEY);
            $spec['tags'] = array_values(array_filter($spec['tags'], fn (array $tag) => $tag['name'] !== 'Super admin'));
            unset($spec['components']['schemas']['Admin'], $spec['components']['schemas']['Workspace']);
        }

        return $spec;
    }

    private static function operation(string $path, string $method, array $op): array
    {
        $out = ['tags' => [$op['tag']], 'summary' => $op['summary']];
        if (isset($op['description'])) {
            $out['description'] = $op['description'];
        }
        $parameters = [];
        preg_match_all('/\{(\w+)\}/', $path, $m);
        foreach ($m[1] as $name) {
            $parameters[] = ['name' => $name, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']];
        }
        $query = $op['query'] ?? [];
        $returns = $op['returns'] ?? 'ok';
        if (str_starts_with($returns, 'list:')) {
            $query += ['page' => ['integer', 'Page number, from 1.'], 'per_page' => ['integer', '1 to 100, 25 when not given.']];
        }
        foreach ($query as $name => $def) {
            [$type, $text, $enum] = self::def($def);
            $parameters[] = array_filter(['name' => $name, 'in' => 'query', 'description' => $text, 'schema' => self::type($type, $enum)]);
        }
        if ($parameters) {
            $out['parameters'] = $parameters;
        }
        if (! empty($op['body'])) {
            $props = [];
            foreach ($op['body'] as $name => $def) {
                [$type, $text, $enum] = self::def($def);
                $props[$name] = self::type($type, $enum) + ($text ? ['description' => $text] : []);
            }
            $schema = ['type' => 'object', 'properties' => $props];
            if (! empty($op['required'])) {
                $schema['required'] = $op['required'];
            }
            $out['requestBody'] = ['required' => ! empty($op['required']), 'content' => ['application/json' => ['schema' => $schema]]];
        }
        $out['responses'] = self::responses($method, $returns, $path);

        return $out;
    }

    private static function responses(string $method, string $returns, string $path): array
    {
        $ref = fn (string $name) => ['$ref' => "#/components/schemas/{$name}"];
        $json = fn (array $schema) => ['content' => ['application/json' => ['schema' => $schema]]];
        [$kind, $name] = str_contains($returns, ':') ? explode(':', $returns, 2) : [$returns, null];
        $ok = match ($kind) {
            'list' => ['200' => ['description' => 'A page of results'] + $json(['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => $ref($name)], 'meta' => $ref('Page')]])],
            'all' => ['200' => ['description' => 'The results'] + $json(['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => $ref($name)]]])],
            'created' => ['201' => ['description' => 'Created'] + $json(['type' => 'object', 'properties' => ['data' => $ref($name)]])],
            'object' => ['200' => ['description' => 'OK'] + $json(['type' => 'object', 'properties' => ['data' => ['type' => 'object']]])],
            'ok' => ['200' => ['description' => 'Done'] + $json(['type' => 'object', 'properties' => ['data' => ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean'], 'message' => ['type' => 'string']]]]])],
            default => ['200' => ['description' => 'OK'] + $json(['type' => 'object', 'properties' => ['data' => $ref($returns)]])],
        };
        $errors = ['401' => 'Missing or wrong token', '429' => 'Too many requests'];
        if ($method !== 'get') {
            $errors += ['402' => 'Read-only workspace or plan limit reached', '403' => 'The token or role does not allow this', '422' => 'A field is not valid, or the action is refused'];
        } else {
            $errors += ['403' => 'The token or role does not allow this', '422' => 'A query value is not valid'];
        }
        if (str_contains($path, '{')) {
            $errors['404'] = 'Not found (or not yours to see)';
        }
        ksort($errors);
        foreach ($errors as $code => $text) {
            $ok[(string) $code] = ['description' => $text] + $json($ref('Error'));
        }

        return $ok;
    }

    private static function object(array $fields): array
    {
        $props = [];
        foreach ($fields as $name => $def) {
            [$type, $text, $enum] = self::def($def);
            $props[$name] = self::type($type, $enum) + ($text ? ['description' => $text] : []);
        }

        return ['type' => 'object', 'properties' => $props];
    }

    /** @return array{0:string,1:?string,2:?array} */
    private static function def(string|array $def): array
    {
        return is_array($def) ? [$def[0], $def[1] ?? null, $def[2] ?? null] : [$def, null, null];
    }

    private static function type(string $type, ?array $enum = null): array
    {
        $nullable = str_ends_with($type, '?');
        $type = rtrim($type, '?');
        $schema = match (true) {
            in_array($type, ['string', 'integer', 'number', 'boolean', 'object'], true) => ['type' => $type],
            $type === 'datetime' => ['type' => 'string', 'format' => 'date-time'],
            $type === 'date' => ['type' => 'string', 'format' => 'date'],
            str_starts_with($type, 'array:') => ['type' => 'array', 'items' => self::type(substr($type, 6))],
            default => ['$ref' => "#/components/schemas/{$type}"],
        };
        if ($enum) {
            $schema['enum'] = array_values($enum);
        }
        if ($nullable && ! isset($schema['$ref'])) {
            $schema['nullable'] = true;
        }

        return $schema;
    }
}
