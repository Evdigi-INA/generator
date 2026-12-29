<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use Illuminate\Support\Facades\Artisan;

class SidebarStep extends CrudStep
{
    public function label(): string
    {
        return 'Checking sidebar';
    }

    public function shouldRun(array $request): bool
    {
        return ($request['generate_variant'] ?? '') !== 'api' && empty($request['is_simple_generator']);
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        $sidebarPath = resource_path('views/layouts/sidebar.blade.php');

        if (! file_exists($sidebarPath)) {
            return;
        }

        $sidebar = (string) file_get_contents($sidebarPath);

        /** if the sidebar is static, then must be regenerated to update new menus */
        if (! str($sidebar)->contains("\$permissions = empty(\$menu['permission'])")) {
            Artisan::call('generator:sidebar dynamic');
        }
    }
}
