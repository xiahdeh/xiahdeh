<?php

namespace Modules\Admin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Admin\Domain\Updates\Installer;
use Modules\Admin\Domain\Updates\UpdateState;

/**
 * "Install now": does the next step of the update that is waiting, right away, instead of waiting for the next pass of the
 * scheduler (on a host whose scheduler passes every 15 minutes the two steps would take half an hour). It is the very same
 * {@see Installer::tick()} the scheduler runs, so every guard, backup and automatic rollback still applies; the page calls
 * this address once for each step until the update is over (see 01-updates.js), and the scheduler stays the safety net.
 *
 * The address is open during maintenance (bootstrap/app.php): the first step puts the site in maintenance mode and the
 * second one must still get through, whoever asks has to be an administrator signed in.
 */
final class UpdateAdvanceController
{
    public function __invoke(Installer $installer, UpdateState $states): JsonResponse
    {
        // The answer is built BEFORE the files are replaced: after the first step nothing new may be loaded from disk.
        $response = response()->json(['step' => null, 'status' => UpdateState::IDLE, 'error' => null]);

        $step = $installer->tick();
        $state = $states->get();
        $response->setData(['step' => $step, 'status' => $state['status'], 'error' => $state['error']]);

        // The files of the site were just replaced while this request keeps running: send the answer and stop, as the
        // scheduler's command does, so nothing loads a mix of old and new classes. The next step is a new request.
        if ($step === 'applied' && ! app()->runningUnitTests()) {
            $response->send();
            exit;
        }

        return $response;
    }
}
