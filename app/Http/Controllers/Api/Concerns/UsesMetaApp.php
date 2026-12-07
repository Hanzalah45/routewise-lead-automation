<?php

namespace App\Http\Controllers\Api\Concerns;

use App\Models\Workspace;
use App\Services\Integrations\MetaApp;
use App\Support\CurrentWorkspace;

/** Meta posts either to the platform's address (the platform app) or to a company's own address, which carries that company's key. */
trait UsesMetaApp
{
    /**
     * @return array{secret:string,verify:string,only:?int} "only" is the one workspace a company's own app may deliver into.
     *                                                      404 when the address has no app behind it.
     */
    private function metaApp(?string $key, string $platformSecret, string $platformVerify): array
    {
        if ($key === null) {
            return ['secret' => $platformSecret, 'verify' => $platformVerify, 'only' => null];
        }
        $id = MetaApp::workspaceIdForKey($key);
        $workspace = $id ? Workspace::where('id', $id)->where('status', 'active')->first() : null;
        abort_if(! $workspace, 404);
        [$secret, $verify] = app(CurrentWorkspace::class)->runAs($workspace, fn () => [(string) MetaApp::secret(), (string) MetaApp::verifyToken()]);

        return ['secret' => $secret, 'verify' => $verify, 'only' => $workspace->id];
    }
}
