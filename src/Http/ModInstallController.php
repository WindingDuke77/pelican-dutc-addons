<?php

namespace WindingDuke77\DutcGames\Http;

use App\Http\Controllers\Api\Remote\Servers\ServerInstallController;
use App\Http\Requests\Api\Remote\InstallationDataRequest;
use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use WindingDuke77\DutcGames\Services\ModRunner;

/** Pelican's own answers to Wings about installs, except while a mod script is waiting on the server. */
class ModInstallController extends ServerInstallController
{
    public function index(Request $request, Server $server): JsonResponse
    {
        // Also checks that the node may ask about this server.
        $egg = parent::index($request, $server);

        if (!($run = ModRunner::waiting($server))) {
            return $egg;
        }

        return new JsonResponse([
            'container_image' => config('dutc-games.mod_library.image'),
            'entrypoint' => 'bash',
            'script' => $run->data['script'],
        ]);
    }

    public function store(InstallationDataRequest $request, Server $server): JsonResponse
    {
        // A failed mod script must not lock the server as a failed reinstall does.
        if ($server->node->is($request->attributes->get('node')) && ModRunner::finish($server, $request->boolean('successful'))) {
            return new JsonResponse([], Response::HTTP_NO_CONTENT);
        }

        return parent::store($request, $server);
    }
}
