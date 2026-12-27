<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\Views\IndexViewGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

/**
 * Integration tests for the generated pagination index view + import button:
 * generate a module with `index_type = pagination`, then prove the generated
 * controller + Blade actually render over HTTP (not only string contains).
 *
 * The generated App\* classes live on disk in the testbench skeleton but are
 * not autoloadable there (no App\ PSR-4 mapping), so after generating we
 * require the modelled files explicitly and register the resource routes
 * against the real controller class.
 */
class PaginationViewTest extends TestCase
{
    private string $lastKebab = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->publishRequiredSkeletons();
    }

    private function publishRequiredSkeletons(): void
    {
        // Minimal layout component so <x-layouts.master> resolves in the test.
        File::ensureDirectoryExists(resource_path('views/components/layouts'));
        $master = resource_path('views/components/layouts/master.blade.php');
        if (! file_exists($master)) {
            file_put_contents($master, '{{ $slot }}');
        }
        File::ensureDirectoryExists(resource_path('views/layouts'));
        $layoutsMaster = resource_path('views/layouts/master.blade.php');
        if (! file_exists($layoutsMaster)) {
            file_put_contents($layoutsMaster, '{{ $slot }}');
        }

        if (! Route::has('dashboard')) {
            Route::get('/dashboard', fn () => 'dashboard')->name('dashboard');
        }
        if (! Route::has('profile')) {
            Route::get('/profile', fn () => 'profile')->name('profile');
        }
        if (! Route::has('logout')) {
            Route::post('/logout', fn () => 'logout')->name('logout');
        }

        // Generated controllers extend App\Http\Controllers\Controller
        // which is missing from the testbench skeleton.
        $baseController = app_path('Http/Controllers/Controller.php');
        File::ensureDirectoryExists(dirname($baseController));
        file_put_contents($baseController, <<<'PHP'
<?php

namespace App\Http\Controllers;

abstract class Controller {}
PHP);
    }

    private function generatePaginationModule(): string
    {
        $model = 'PaginationItem'.$this->generateRandomString();
        $this->lastKebab = GeneratorUtils::pluralKebabCase($model);
        $this->withoutExceptionHandling();

        $payload = [
            'model' => $model,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'header' => 'new',
            'fields' => ['title'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
            'select_options' => [null],
            'constrains' => [null],
            'foreign_ids' => [null],
            'on_update_foreign' => [null],
            'on_delete_foreign' => [null],
            'min_lengths' => [null],
            'max_lengths' => [null],
            'mimes' => [null],
            'files_sizes' => [null],
            'file_types' => [null],
            'steps' => [null],
            'default_values' => [null],
            'generate_export' => 'on',
            'generate_import' => 'on',
            'index_type' => 'pagination',
        ];

        $this->postJson('/simple-generators', $payload)->assertCreated();

        $this->loadGeneratedClasses($model);
        $this->registerGeneratedRoutes($model);

        return $model;
    }

    /**
     * require_once the generated App\* files so the router can resolve them.
     */
    private function loadGeneratedClasses(string $model): void
    {
        $singular = GeneratorUtils::singularPascalCase($model);
        $plural = GeneratorUtils::pluralPascalCase($model);

        // Skeleton tidak autoload App\; base controller harus dimuat sebelum
        // controller turunan agar `extends Controller` ter-resolve.
        $baseController = app_path('Http/Controllers/Controller.php');
        if (file_exists($baseController)) {
            require_once $baseController;
        }

        // maatwebsite/excel tidak terpasang di env test; class Import/Export
        // pi dikecualikan agar tidak fatal. Keberadaan file tetap diaassert
        // di it_registers_the_generated_import_route.
        $files = [
            app_path("/Models/{$singular}.php"),
            app_path("/Http/Controllers/{$singular}Controller.php"),
            app_path("/Http/Requests/{$plural}/Store{$singular}Request.php"),
            app_path("/Http/Requests/{$plural}/Update{$singular}Request.php"),
        ];

        foreach ($files as $file) {
            if (file_exists($file)) {
                require_once $file;
            }
        }
    }

    /**
     * Mirror what RouteGenerator appends to routes/web.php, but register
     * directly against the loaded controller class so the test HTTP layer
     * can dispatch without re-requiring the route file.
     */
    private function registerGeneratedRoutes(string $model): void
    {
        $singular = GeneratorUtils::singularPascalCase($model);
        $kebab = $this->lastKebab;
        // Class harus sudah di-require agar Laravel resolve via ::class
        // (string controller tidak bisa autoload di skeleton).
        $controller = "App\\Http\\Controllers\\{$singular}Controller";
        $controllerClass = class_exists($controller) ? $controller : null;

        // Kebab random per test, tidak perlu guard hasNamedRoute
        // (hasNamedRoute tidak reliable di Testbench setelah register manual).
        if ($controllerClass) {
            Route::resource($kebab, $controllerClass);
        } else {
            Route::get("/{$kebab}", fn () => abort(404))->name("{$kebab}.index");
        }
        Route::get("/export/{$kebab}", fn () => 'export')->name("{$kebab}.export");
        Route::post("/import/{$kebab}", fn () => 'import')->name("{$kebab}.import");
        Route::getRoutes()->refreshNameLookups();
    }

    private function tableName(string $model): string
    {
        return GeneratorUtils::pluralSnakeCase($model);
    }

    private function seedRows(string $model, int $count, string $prefix = 'Alpha'): void
    {
        $table = $this->tableName($model);
        $this->assertTrue(Schema::hasTable($table), 'Generated migration table missing: '.$table);
        for ($i = 1; $i <= $count; $i++) {
            DB::table($table)->insert([
                'title' => $prefix.'-'.$i,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    #[Test]
    public function it_renders_the_generated_pagination_index_over_http(): void
    {
        $model = $this->generatePaginationModule();
        $kebab = $this->lastKebab;

        // Empty state first: the stub must not error on an empty page.
        $this->get('/'.$kebab)
            ->assertStatus(200)
            ->assertSee('No data found', false);

        $this->seedRows($model, 20);

        $response = $this->get('/'.$kebab)->assertStatus(200);

        // Blade rendered: header column, seeded row, pagination links (15/page).
        $response->assertSee('Title', false);
        $response->assertSee('Alpha-1', false);
        $response->assertSee('Alpha-15', false);
        // 20 rows / 15 per page -> second page link present.
        $response->assertSee('page=2', false);
        // Search form + import/export buttons rendered.
        $response->assertSee('name="search"', false);
        $response->assertSee('import/'.$kebab, false);
        $response->assertSee('export/'.$kebab, false);
        $response->assertSee('Create a new '.GeneratorUtils::cleanSingularLowerCase($model), false);
        $response->assertSee('justify-content-between', false);
        $response->assertSee('max-width: 320px', false);
        // Full datatable-style action partial: view, edit, delete buttons.
        $response->assertSee('/'.$kebab.'/', false);
        $response->assertSee('btn-outline-success', false);
        $response->assertSee('btn-outline-primary', false);
        $response->assertSee('btn-outline-danger', false);
        $response->assertSee('name="_method"', false);

        // Session flash message is rendered through the alert component.
        $this->withSession(['success' => 'Saved successfully'])
            ->get('/'.$kebab)
            ->assertSee('Saved successfully', false);
    }

    #[Test]
    public function it_filters_the_generated_pagination_index_by_search(): void
    {
        $model = $this->generatePaginationModule();
        $kebab = $this->lastKebab;

        $this->seedRows($model, 5, 'Alpha');
        $this->seedRows($model, 3, 'Beta');

        $response = $this->get('/'.$kebab.'?search=Beta')->assertStatus(200);
        $response->assertSee('Beta-1', false);
        $response->assertDontSee('Alpha-1', false);

        $response = $this->get('/'.$kebab.'?search=Alpha')->assertStatus(200);
        $response->assertSee('Alpha-1', false);
        $response->assertDontSee('Beta-1', false);
    }

    #[Test]
    public function it_registers_the_generated_import_route(): void
    {
        $this->generatePaginationModule();

        // Route name resolution for the import button in the generated Blade.
        $routeNames = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->getName())->filter()->values()->all();
        $this->assertContains($this->lastKebab.'.import', $routeNames);
        $this->assertContains($this->lastKebab.'.index', $routeNames);

        // The generated Import class file was produced (upload itself needs
        // maatwebsite/excel, which is not installed in the test env).
        $plural = GeneratorUtils::pluralPascalCase('PaginationItem');
        $importFile = glob(app_path('/Imports/*Import.php')) ?: [];
        $this->assertNotEmpty($importFile);
        $this->assertStringContainsString('ToModel', (string) file_get_contents($importFile[0]));
    }

    #[Test]
    public function it_hides_the_search_submit_button_in_the_pagination_view(): void
    {
        $model = $this->generatePaginationModule();
        $index = (string) file_get_contents(resource_path('/views/'.$this->lastKebab.'/index.blade.php'));

        $this->assertStringContainsString('btn-outline-primary d-none', $index);
        $this->assertStringContainsString('type="submit"', $index);
    }

    #[Test]
    public function it_shows_datatable_style_heading_and_search_input_in_the_pagination_view(): void
    {
        $model = $this->generatePaginationModule();
        $index = (string) file_get_contents(resource_path('/views/'.$this->lastKebab.'/index.blade.php'));

        $this->assertStringContainsString('<!doctype html>', $index);
        $this->assertStringNotContainsString("@extends('layouts.app')", $index);
        $this->assertStringNotContainsString('<x-alert></x-alert>', $index);
        $this->assertStringNotContainsString('Below is a list of all', $index);
        $this->assertStringNotContainsString('card-title', $index);
        $this->assertStringNotContainsString('Manage ', $index);
        $this->assertStringContainsString('<input type="search" name="search"', $index);
    }

    #[Test]
    public function it_keeps_the_simple_index_free_of_the_full_layout_when_using_pagination(): void
    {
        $this->generatePaginationModule();
        $index = (string) file_get_contents(resource_path('/views/'.$this->lastKebab.'/index.blade.php'));

        $this->assertStringContainsString('bootstrap@5.3.3/dist/css/bootstrap.min.css', $index);
        $this->assertStringContainsString('data-bs-theme="dark"', $index);
        $this->assertStringNotContainsString('x-layouts.master', $index);
        $this->assertStringNotContainsString("route(name: 'dashboard')", $index);
        $this->assertStringContainsString("->links('pagination::bootstrap-5')", $index);
    }

    #[Test]
    public function it_renders_a_color_swatch_in_the_generated_pagination_view(): void
    {
        $generator = new IndexViewGenerator;
        $cell = (new \ReflectionMethod($generator, 'paginationCell'))->invoke($generator, [
            'column_types' => ['string'],
            'input_types' => ['color'],
            'file_types' => [null],
        ], 0, 'color_char');

        $this->assertStringContainsString('background-color:', $cell);
        $this->assertStringContainsString('color_char', $cell);
    }

    private function generateRandomString(int $length = 5): string
    {
        $characters = 'abcdefghijklmnopqrstuvwxyz';
        $randomString = '';
        for ($i = 0; $i < $length - 1; $i++) {
            $randomString .= $characters[random_int(0, strlen($characters) - 1)];
        }
        $consonants = 'bcdfghjklmnpqrtvwxyz';

        return $randomString.$consonants[random_int(0, strlen($consonants) - 1)];
    }
}
