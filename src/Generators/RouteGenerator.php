<?php

namespace EvdigiIna\Generator\Generators;

use EvdigiIna\Generator\Enums\GeneratorVariant;
use Illuminate\Support\Facades\File;
use RuntimeException;

class RouteGenerator
{
    /**
     * Generate a route on web.php.
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        $model = GeneratorUtils::setModelName($request['model'], 'default');
        $path = GeneratorUtils::getModelLocation($request['model']);

        $modelNameSingularPascalCase = GeneratorUtils::singularPascalCase($model);
        $modelNamePluralKebabCase = GeneratorUtils::pluralKebabCase($model);

        $withAuth = (bool) ($request['with_auth'] ?? false);
        $protectedByDefault = ! isset($request['is_simple_generator']) && GeneratorUtils::checkGeneratorVariant() != GeneratorVariant::SINGLE_FORM->value;
        $middleware = GeneratorUtils::isGenerateApi() || (! $withAuth && ! $protectedByDefault)
            ? ''
            : "->middleware('auth')";

        $routeFacade = GeneratorUtils::isGenerateApi() ? "Route::apiResource('" : "Route::resource('";
        $controllerPath = '';

        if ($path !== '') {
            if (GeneratorUtils::isGenerateApi()) {
                $controllerClass = "\n".$routeFacade.$modelNamePluralKebabCase."', App\Http\Controllers\Api\\";
                $controllerPath = "App\Http\Controllers\Api\\".$path.'\\'.$modelNameSingularPascalCase.'Controller::class';
            } else {
                $controllerPath = "App\Http\Controllers\\".$path.'\\'.$modelNameSingularPascalCase.'Controller::class';
                $controllerClass = "\n".$routeFacade.$modelNamePluralKebabCase."', App\Http\Controllers\\";
            }

            $controllerClass .= str_replace('/', '\\', $path).'\\';
        } else {
            if (GeneratorUtils::isGenerateApi()) {
                $controllerClass = "\n".$routeFacade.$modelNamePluralKebabCase."', App\Http\Controllers\Api\\";
                $controllerPath = "App\Http\Controllers\Api\\".$modelNameSingularPascalCase.'Controller::class';
            } else {
                $controllerPath = "App\Http\Controllers\\".$modelNameSingularPascalCase.'Controller::class';
                $controllerClass = "\n".$routeFacade.$modelNamePluralKebabCase."', App\Http\Controllers\\";
            }
        }

        $controllerClass .= $modelNameSingularPascalCase.'Controller::class)'.$middleware;

        $controllerClass .= GeneratorUtils::checkGeneratorVariant() == GeneratorVariant::SINGLE_FORM->value ? "->only(['index', 'store']);" : ';';

        $routeFile = base_path(GeneratorUtils::isGenerateApi() ? 'routes/api.php' : 'routes/web.php');

        // Append once only, so generating the same model again keeps a single route line.
        if (! $this->routeExists(routeFile: $routeFile, route: $controllerClass)) {
            File::append($routeFile, $controllerClass);
        }

        if (isset($request['generate_export']) && $request['generate_export'] == 'on') {
            $exportRoute = "\nRoute::get('/export/$modelNamePluralKebabCase', [$controllerPath, 'export'])->name('$modelNamePluralKebabCase.export')$middleware;";

            if (! $this->routeExists(routeFile: $routeFile, route: $exportRoute)) {
                File::append($routeFile, $exportRoute);
            }
        }

        if (isset($request['generate_import']) && $request['generate_import'] == 'on' && GeneratorUtils::checkGeneratorVariant() != GeneratorVariant::SINGLE_FORM->value) {
            $importRoute = "\nRoute::post('/import/$modelNamePluralKebabCase', [$controllerPath, 'import'])->name('$modelNamePluralKebabCase.import')$middleware;";

            if (! $this->routeExists(routeFile: $routeFile, route: $importRoute)) {
                File::append($routeFile, $importRoute);
            }
        }
    }

    /**
     * Check whether the exact route line is already in the route file.
     */
    protected function routeExists(string $routeFile, string $route): bool
    {
        if (! file_exists($routeFile)) {
            return false;
        }

        $content = file_get_contents($routeFile);

        if ($content === false) {
            throw new RuntimeException(message: "Unable to read {$routeFile}.");
        }

        return str_contains($content, trim($route));
    }
}
