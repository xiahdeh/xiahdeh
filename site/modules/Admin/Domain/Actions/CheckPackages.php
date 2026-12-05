<?php

namespace Modules\Admin\Domain\Actions;

use Modules\Admin\Domain\Notifications\SecurityAdvisoryFound;
use Modules\Admin\Domain\Support\Administrators;
use Modules\Admin\Domain\Updates\PackageMonitor;
use Modules\Admin\Domain\Updates\PackageReport;
use Throwable;

/**
 * Asks the public registry about the installed packages and keeps the answer. The administrators get an e-mail for an
 * advisory they were not told about yet (the very first check only records what already exists, so enabling the feature
 * does not flood anyone). Nothing is changed on the site.
 */
final class CheckPackages
{
    public function __construct(
        private readonly PackageMonitor $monitor,
        private readonly PackageReport $report,
        private readonly Administrators $administrators,
    ) {}

    /** @return bool false when the registry could not be reached (the previous answer stays) */
    public function __invoke(): bool
    {
        $result = $this->monitor->check();
        if ($result === null) {
            return false;
        }

        $previous = $this->report->get();
        $announced = isset($previous['announced']) ? $previous['announced'] : null;
        $ids = array_column($result['advisories'], 'id');
        $new = $announced === null ? [] : array_values(array_filter($result['advisories'], fn (array $advisory) => ! in_array($advisory['id'], $announced, true)));

        // Written first: if the mail fails, the page is up to date and the next run does not re-announce what was sent.
        $this->report->put($result + ['announced' => array_values(array_unique(array_merge($announced ?? [], $ids)))]);

        if ($new !== []) {
            try {
                $this->administrators->notify(new SecurityAdvisoryFound($new));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return true;
    }
}
