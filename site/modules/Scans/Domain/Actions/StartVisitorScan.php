<?php

namespace Modules\Scans\Domain\Actions;

use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;

/** Asks the engine, as a visitor, to scan an address and to e-mail the report to the person who asked and agreed. */
final class StartVisitorScan
{
    /**
     * @return string the public token of the queued scan (the link of its result page)
     *
     * @throws EngineException
     */
    public function __invoke(string $address, string $email, string $locale): string
    {
        $scan = Engine::forVisitors()->createVisitorScan(StartScan::normalize($address), $email, $locale === 'en' ? 'en' : 'fr');

        return $scan['token'];
    }
}
