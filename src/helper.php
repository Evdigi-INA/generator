<?php

use EvdigiIna\Generator\Generators\GeneratorUtils;

/**
 * Check the sidebar menu with the current Uri
 */
if (! function_exists('is_active_menu')) {
    /**
     * @param  string|array<int, string>  $route
     */
    function is_active_menu(string|array $route): string
    {
        return GeneratorUtils::isActiveMenu($route);
    }
}
