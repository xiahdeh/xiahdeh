<?php

namespace Modules\Core\Console;

use Illuminate\Console\Command;
use Modules\Core\Module\ModuleRegistry;
use Modules\Core\Support\Slots;

class ListModules extends Command
{
    protected $signature = 'xiahdeh:modules';

    protected $description = 'List the modules, their status and the slot contributions';

    public function handle(ModuleRegistry $registry, Slots $slots): int
    {
        $rows = [['core', 'loaded', '', 'shared kernel']];
        foreach ($registry->all() as $slug => $module) {
            $rows[] = [$slug, $module['status'], $module['error'] ?? '', $module['provider']];
        }
        $this->table(['Module', 'Status', 'Reason', 'Provider'], $rows);

        $contributions = [];
        foreach ($slots->describe() as $slot => $items) {
            foreach ($items as $item) {
                $contributions[] = [$slot, $item['module'] ?? '-', $item['target'], $item['priority']];
            }
        }
        if ($contributions !== []) {
            $this->newLine();
            $this->table(['Slot', 'From', 'Target', 'Priority'], $contributions);
        }

        return in_array('failed', array_column($registry->all(), 'status'), true) ? self::FAILURE : self::SUCCESS;
    }
}
