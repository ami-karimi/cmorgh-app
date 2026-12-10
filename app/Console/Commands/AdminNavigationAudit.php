<?php

namespace App\Console\Commands;

use App\Navigation\AdminNavigation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Route;

/**
 * Reports whether every admin GET route is either in the shared navigation
 * registry or explicitly declared as a contextual screen.
 */
class AdminNavigationAudit extends Command
{
    protected $signature = 'admin:navigation-audit {--strict : Return a failure exit code when a page is unreachable}';

    protected $description = 'Audit admin routes against the shared navigation registry';

    public function handle(): int
    {
        $menu = AdminNavigation::allRouteNames();
        $contextual = AdminNavigation::contextualRouteNames();

        $rows = [];
        $missing = [];
        $broken = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (! str_starts_with($name, 'admin.') || ! in_array('GET', $route->methods(), true)) {
                continue;
            }

            if (in_array($name, $menu, true)) {
                $status = 'منو';
            } elseif (isset($contextual[$name])) {
                $parent = $contextual[$name];
                $status = in_array($parent, $menu, true) ? 'زیرصفحه ' . $parent : 'والد نامعتبر';
                if (! in_array($parent, $menu, true)) {
                    $broken[] = $name;
                }
            } else {
                $status = 'بدون مسیر دسترسی';
                $missing[] = $name;
            }

            $rows[] = [$name, $status];
        }

        foreach ($menu as $name) {
            if (! Route::has($name)) {
                $broken[] = $name;
            }
        }

        $this->table(['Route', 'وضعیت'], $rows);

        $this->newLine();
        $this->line('منو: ' . count($menu) . ' | زیرصفحه‌های عمدی: ' . count($contextual) . ' | بدون مسیر: ' . count($missing));

        if ($missing !== []) {
            $this->error('Routeهای بدون مسیر دسترسی:');
            foreach ($missing as $name) {
                $this->line('  - ' . $name);
            }
        }

        if ($broken !== []) {
            $this->error('Routeهای نامعتبر در رجیستری:');
            foreach (array_unique($broken) as $name) {
                $this->line('  - ' . $name);
            }
        }

        $failed = $missing !== [] || $broken !== [];

        if ($this->option('strict') && $failed) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
