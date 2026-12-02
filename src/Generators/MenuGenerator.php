<?php

namespace EvdigiIna\Generator\Generators;

use ParseError;
use RuntimeException;

class MenuGenerator
{
    /**
     * Generate a menu from a given array.
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        if (empty($request['is_simple_generator']) && ! GeneratorUtils::isGenerateApi()) {
            $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
            $configSidebar = $this->currentSidebars();

            /** @var array<int, array{menus: array<int, array{submenus: array<int, array<string, mixed>>, title: string, route: string|null, permission: string|null, permissions?: array<int, string>}>, permissions?: array<int, string>}> $configSidebar */
            if ($request['header'] == 'new') {
                $this->generateNewAllMenu(
                    request: $request,
                    model: $model,
                    configSidebar: $configSidebar
                );
            } elseif ($request['menu'] == 'new') {
                $this->generateNewMenu(
                    request: $request,
                    model: $model,
                    configSidebar: $configSidebar
                );
            } else {
                $menu = json_decode(json: (string) $request['menu'], associative: true);

                if (! is_array($menu) || ! isset($menu['sidebar'], $menu['menus'])) {
                    throw new RuntimeException(message: 'The selected menu payload is invalid.');
                }

                $this->generateNewSubMenu(
                    menu: $menu,
                    model: $model,
                    configSidebar: $configSidebar,
                );
            }
        }
    }

    /**
     * Generate a all new sidebar menu(header, menu and submenu) on config.
     *
     * @param  array<string, mixed>  $request
     * @param  array<int, array<string, mixed>>  $configSidebar
     */
    protected function generateNewAllMenu(array $request, string $model, array $configSidebar): void
    {
        $newConfigSidebar = [
            'header' => GeneratorUtils::cleanPluralUcWords(string: $request['new_header'] ?? $model),
            'permissions' => [GeneratorUtils::cleanSingularLowerCase(string: $model).' view'],
            'menus' => [],
        ];

        $newMenu = $this->setNewMenu(
            title: GeneratorUtils::cleanPluralUcWords(string: $request['new_menu'] ?? $model),
            icon: $request['new_icon'] ?? '<i class="bi bi-collection-fill"></i>',
            route: '/'.GeneratorUtils::pluralKebabCase(string: $model),
            submenu: $request['new_submenu'] ?? null,
            model: $model
        );

        if ($this->routeAlreadyExists(sidebars: $configSidebar, route: $newMenu['submenus'][0]['route'] ?? $newMenu['route'])) {
            return;
        }

        // push new menu to new config sidebar.menu
        $newConfigSidebar['menus'][] = $newMenu;

        // push new config sidebar to old config sidebar
        $configSidebar[] = $newConfigSidebar;

        $stringCode = $this->convertJsonToArrayString(replace: $this->removeDuplicates(sidebars: $configSidebar));

        $this->generateFile(jsonToArrayString: $stringCode);
    }

    /**
     * Generate a new sidebar menu on config.
     *
     * @param  array<string, mixed>  $request
     * @param  array<int, array<string, mixed>>  $configSidebar
     */
    protected function generateNewMenu(array $request, string $model, array $configSidebar): void
    {
        $newMenu = $this->setNewMenu(
            title: GeneratorUtils::cleanPluralUcWords(string: $request['new_menu'] ?? $model),
            icon: $request['new_icon'] ?? '<i class="bi bi-collection-fill"></i>',
            route: '/'.GeneratorUtils::pluralKebabCase(string: $model),
            submenu: $request['new_submenu'] ?? null,
            model: $model
        );

        if (! isset($configSidebar[$request['header']])) {
            throw new RuntimeException(message: 'The selected sidebar header could not be found in config/generator.php.');
        }

        if ($this->routeAlreadyExists(sidebars: $configSidebar, route: $newMenu['submenus'][0]['route'] ?? $newMenu['route'])) {
            return;
        }

        // push to permissions on header
        $configSidebar[$request['header']]['permissions'][] = GeneratorUtils::cleanSingularLowerCase(string: $model).' view';

        // push new menu
        $configSidebar[$request['header']]['menus'][] = $newMenu;

        $stringCode = $this->convertJsonToArrayString(replace: $this->removeDuplicates(sidebars: $configSidebar));

        $this->generateFile(jsonToArrayString: $stringCode);
    }

    /**
     * Generate a new sidebar submenu on config.
     *
     * @param  array<string, mixed>  $menu
     * @param  array<int, array{menus: array<int, array{submenus: array<int, array<string, mixed>>, title: string, route: string|null, permission: string|null, permissions?: array<int, string>}>, permissions?: array<int, string>}>  $configSidebar
     */
    protected function generateNewSubMenu(array $menu, string $model, array $configSidebar): void
    {
        $indexSidebar = $menu['sidebar'] ?? null;
        $indexMenu = $menu['menus'] ?? null;

        if (! is_numeric($indexSidebar) || ! is_numeric($indexMenu)) {
            throw new RuntimeException(message: 'The selected menu could not be found in config/generator.php.');
        }

        $indexSidebar = (int) $indexSidebar;
        $indexMenu = (int) $indexMenu;

        $newPermission = GeneratorUtils::cleanSingularLowerCase(string: $model).' view';
        $newRoute = '/'.GeneratorUtils::pluralKebabCase(string: $model);

        if (! isset($configSidebar[$indexSidebar]['menus'][$indexMenu])) {
            throw new RuntimeException(message: 'The selected menu could not be found in config/generator.php.');
        }

        if ($this->routeAlreadyExists(sidebars: $configSidebar, route: $newRoute)) {
            return;
        }

        if (count(value: $configSidebar[$indexSidebar]['menus'][$indexMenu]['submenus']) == 0) {
            // convert menu to submenu
            $configSidebar[$indexSidebar]['menus'][$indexMenu]['submenus'][] = [
                'title' => $configSidebar[$indexSidebar]['menus'][$indexMenu]['title'],
                'route' => $configSidebar[$indexSidebar]['menus'][$indexMenu]['route'],
                'permission' => $configSidebar[$indexSidebar]['menus'][$indexMenu]['permission'],
            ];

            $configSidebar[$indexSidebar]['menus'][$indexMenu]['permissions'][] = $configSidebar[$indexSidebar]['menus'][$indexMenu]['permission'];
        }

        /**
         * Push new submenu
         */
        $configSidebar[$indexSidebar]['menus'][$indexMenu]['submenus'][] = [
            'title' => GeneratorUtils::cleanPluralUcWords(string: $model),
            'route' => $newRoute,
            'permission' => $newPermission,
        ];

        $configSidebar[$indexSidebar]['permissions'][] = $newPermission;
        $configSidebar[$indexSidebar]['menus'][$indexMenu]['route'] = null;
        $configSidebar[$indexSidebar]['menus'][$indexMenu]['permission'] = null;
        $configSidebar[$indexSidebar]['menus'][$indexMenu]['permissions'][] = $newPermission;

        $stringCode = $this->convertJsonToArrayString(replace: $this->removeDuplicates(sidebars: $configSidebar));

        $this->generateFile(jsonToArrayString: $stringCode);
    }

    /**
     * Read the sidebars from the config file instead of the boot-time config cache.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function currentSidebars(): array
    {
        $path = config_path('generator.php');

        if (is_file($path)) {
            if (function_exists('opcache_invalidate')) {
                opcache_invalidate(filename: $path, force: true);
            }

            $config = include $path;

            if (is_array($config) && is_array($config['sidebars'] ?? null)) {
                return $config['sidebars'];
            }
        }

        return (array) config(key: 'generator.sidebars');
    }

    /**
     * Check whether a route is already listed, as a menu or as a submenu.
     *
     * @param  array<int, array<string, mixed>>  $sidebars
     */
    protected function routeAlreadyExists(array $sidebars, ?string $route): bool
    {
        if ($route === null) {
            return false;
        }

        foreach ($sidebars as $sidebar) {
            foreach ($sidebar['menus'] ?? [] as $menu) {
                if (($menu['route'] ?? null) === $route) {
                    return true;
                }

                foreach ($menu['submenus'] ?? [] as $submenu) {
                    if (($submenu['route'] ?? null) === $route) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    /**
     * Drop repeated routes and permissions, so running a generator twice keeps the menu stable.
     *
     * @param  array<int, array<string, mixed>>  $sidebars
     * @return array<int, array<string, mixed>>
     */
    protected function removeDuplicates(array $sidebars): array
    {
        $seenRoutes = [];

        foreach ($sidebars as $sidebarIndex => $sidebar) {
            $seenPermissions = [];
            $existingPermissions = $sidebar['permissions'] ?? [];
            $existingMenus = $sidebar['menus'] ?? [];

            $sidebars[$sidebarIndex]['permissions'] = [];

            foreach ($existingPermissions as $permission) {
                if (is_string($permission) && ! isset($seenPermissions[$permission])) {
                    $seenPermissions[$permission] = true;
                    $sidebars[$sidebarIndex]['permissions'][] = $permission;
                }
            }

            $menus = [];

            foreach ($existingMenus as $menu) {
                $route = $menu['route'] ?? null;

                if ($route !== null && isset($seenRoutes[$route])) {
                    continue;
                }

                if ($route !== null) {
                    $seenRoutes[$route] = true;
                }

                $menuPermissions = [];
                $menuPermissionsSeen = [];

                foreach ($menu['permissions'] ?? [] as $permission) {
                    if (is_string($permission) && ! isset($menuPermissionsSeen[$permission])) {
                        $menuPermissionsSeen[$permission] = true;
                        $menuPermissions[] = $permission;
                    }
                }

                $menu['permissions'] = $menuPermissions;

                $submenus = [];

                foreach ($menu['submenus'] ?? [] as $submenu) {
                    $submenuRoute = $submenu['route'] ?? null;

                    if ($submenuRoute !== null && isset($seenRoutes[$submenuRoute])) {
                        continue;
                    }

                    if ($submenuRoute !== null) {
                        $seenRoutes[$submenuRoute] = true;
                    }

                    $submenus[] = $submenu;
                }

                $menu['submenus'] = $submenus;
                $menus[] = $menu;
            }

            $sidebars[$sidebarIndex]['menus'] = $menus;
        }

        return array_values($sidebars);
    }

    /**
     * Replace code on config with newly string code.
     */
    protected function generateFile(string $jsonToArrayString): void
    {
        $path = config_path('generator.php');
        $stringConfig = file_get_contents(filename: $path);

        if ($stringConfig === false) {
            throw new RuntimeException(message: 'The generator config file could not be read.');
        }

        $start = strpos(haystack: $stringConfig, needle: "'sidebars' => [");

        if ($start === false) {
            $start = strpos(haystack: $stringConfig, needle: '"sidebars" => [');
        }

        $end = strrpos(haystack: $stringConfig, needle: '];');

        if ($start === false || $end === false || $end < $start) {
            throw new RuntimeException(message: 'The sidebars block could not be found in config/generator.php.');
        }

        /** "sidebars" is the last key of the config array, so the only thing after it is the closing "]."; */
        $eol = str_contains($stringConfig, "\r\n") ? "\r\n" : "\n";

        $template = str_replace(search: "\r\n", replace: "\n", subject: substr(string: $stringConfig, offset: 0, length: $start))
            ."'sidebars' => ".$jsonToArrayString.",\n];\n";

        // Keep the file on one line ending so the next diff is not the whole file.
        $template = str_replace(search: "\n", replace: $eol, subject: $template);

        try {
            // A broken config file breaks the whole application, so refuse to write one.
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $template, flags: TOKEN_PARSE);
        } catch (ParseError) {
            throw new RuntimeException(message: 'The generated sidebar menu would corrupt config/generator.php, so it was not written.');
        }

        file_put_contents(filename: $path, data: $template);
    }

    /**
     * Set new menu and check if request submenu exist or not, if exist push submenu to menu.
     *
     * @return array<string, mixed>
     */
    protected function setNewMenu(string $title, string $icon, string $route, ?string $submenu, string $model): array
    {
        $newMenu = $submenu ? [
            'title' => GeneratorUtils::cleanPluralUcWords(string: $title),
            'icon' => $icon,
            'route' => null,
            'permission' => null,
            'permissions' => [GeneratorUtils::cleanSingularLowerCase(string: $model).' view'],
            'submenus' => [
                [
                    'title' => GeneratorUtils::cleanPluralUcWords(string: $submenu),
                    'route' => '/'.str(string: GeneratorUtils::pluralKebabCase(string: $model))->remove('/'),
                    'permission' => GeneratorUtils::cleanSingularLowerCase(string: $model).' view',
                ],
            ],
        ] : [
            'title' => GeneratorUtils::cleanPluralUcWords(string: $title),
            'icon' => $icon,
            'route' => '/'.str(string: $route)->remove('/'),
            'permission' => GeneratorUtils::cleanSingularLowerCase(string: $model).' view',
            'permissions' => [],
            'submenus' => [],
        ];

        return $newMenu;
    }

    /**
     * Convert array to string with format like a PHP array.
     *
     * @param  array<array-key, mixed>  $replace
     */
    protected function convertJsonToArrayString(array $replace, int $level = 0): string
    {
        $padding = str_repeat(string: '    ', times: $level + 1);
        $code = "[\n";

        foreach ($replace as $key => $value) {
            $code .= $padding.(is_int($key) ? '' : var_export($key, true).' => ')
                .(is_array($value) ? $this->convertJsonToArrayString(replace: $value, level: $level + 1) : var_export($value, true))
                .",\n";
        }

        return $code.str_repeat(string: '    ', times: $level).']';
    }
}
