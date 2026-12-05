# Usage Guide — CRUD Generator

## generator:crud CLI Command

Generate a complete CRUD module from the terminal without the web UI.

### Quick Start

```bash
php artisan generator:crud Product
```

This generates a `Product` CRUD module with a single `name` field (string, text input). A bare field name is nullable unless `required` is added explicitly (e.g. `title:string`, `email:string:required:unique`). Only the no-`--fields` fallback defaults to a required `name`.

### Options

| Option | Default | Description |
|--------|---------|-------------|
| `--fields=` | `name` | Field definitions (see syntax below) |
| `--variant=` | `default` | Generator variant: `default`, `api`, `single-form` |
| `--soft-deletes` | — | Add `SoftDeletes` trait + `softDeletes()` column |
| `--tests` | — | Generate Pest feature tests |
| `--seeders` | — | Generate a seeder with one sample row, registered in `DatabaseSeeder` |
| `--export` | — | Generate an Excel export action and route |

### Field Syntax

```
--fields=name,email:string:required:unique,qty:integer:required,description:text:required
```

Fields are separated by commas; parts within a field are separated by colons (`name:type:options`):

| Part | Required | Description |
|------|----------|-------------|
| `name` | ✅ | Field name (e.g. `title`, `email`) |
| `type` | — | Column type: `string`, `text`, `integer`, `boolean`, `date`, `decimal`, `foreignId`, etc. Defaults to `string`. |
| `modifiers` | — | Colon-separated flags after the type: `required`, `unique` |

Field names must be unique and may not be `id`; the generator creates the primary key itself. The web UI rejects duplicate or reserved names before any file is written; the CLI validates the model name but not field names yet.

**Input type** is inferred from column type:
- `text` → `textarea`
- `boolean`, `enum`, `foreignId` → `select`
- `date`, `dateTime` → `date`
- `decimal`, `double`, `float`, `integer` → `number`
- `file` → `file`
- Everything else → `text`

**File fields** use the `file` type: `photo:file:image:1024` (image, max KB) or `doc:file:mimes:pdf|docx:2048` (mimes + max KB). Size falls back to `generator.image.size_max` when omitted.

### Examples

**Basic model with two fields:**
```bash
php artisan generator:crud Post --fields=title,body:text:required
```

**With soft deletes, tests, and unique email:**
```bash
php artisan generator:crud User --fields=name,email:string:required:unique,password:string:required --soft-deletes --tests
```

**API variant:**
```bash
php artisan generator:crud Product --fields=name,price:decimal --variant=api
```

### Interactive Mode

Run without arguments for an interactive prompt:

```bash
php artisan generator:crud
```

Full walkthrough:
```
What is the model name? (e.g. Product)
> Product

Generator variant:
  [0] default
  [1] single-form
  [2] api
> 0

Define your fields. Leave name empty to finish.
Field name (or empty to finish)
> title
Type for 'title':
> string
Field name (or empty to finish)
>
Module 'Product' generated successfully!
```

For `enum`, `foreignId`, and `file` types the prompt asks follow-ups (options, related model, file type/size) so the generated field is never missing its required companion data.

### API Variant

The `--variant=api` flag generates API-only output:

```bash
php artisan generator:crud Product --variant=api
```

Differences from default variant:
- Controller extends API controller pattern (returns JSON, no views)
- Generates API resource routes instead of web routes
- No Blade views generated
- Uses API form request with different validation structure
- `is_simple_generator` set to `true` (no sidebar/permission setup)

**API variant:** API variant always generates API output, no Blade views.
```bash
php artisan generator:crud Product --variant=api
```

### Notes

- **No `--fields` provided:** defaults to a single required `name` field. Explicit fields are nullable unless `required` is added.
- **Test dialect:** `--tests` generates Pest tests when the host app has `tests/Pest.php`, otherwise PHPUnit (`TestGenerator::usesPest()` picks the `test`/`test-phpunit` pair, or `test-single-form`/`test-single-form-phpunit` for the single-form variant). With `--soft-deletes` the full-variant test also covers soft delete (`assertSoftDeleted`); single-form registers only `index`+`store` routes, so its test has no delete case.
- **CLI vs Web UI:** CLI sets `is_simple_generator: true` internally, which skips sidebar menu setup and permission generation. Generated modules from CLI are fully functional but won't appear in the sidebar — add them manually or use the web UI for sidebar integration

### Reverting a Generated Module

Every successful run writes a manifest to `storage/app/generator-manifests/{Model}.json` recording the files it created (with their sha256), the migration, the route file before/after, the shared files it touched, and the permissions it added. `generator:revert` reverses all of it:

```bash
php artisan generator:revert Product
```

- Files changed since generation are kept and listed; pass `--force` to delete them anyway.
- The migration file and its `migrations` row are removed, and the table is dropped.
- Generated route lines, sidebar/config snippets, and permissions are removed; shared files are restored to their pre-generate state when they still match what the generator wrote.
- The manifest is deleted, so a name can be reverted only once.

The old name `make:crud` / `make:crud:revert` still works as an alias, but `make:crud` never appears in `php artisan list` — Symfony hides any command whose name is a prefix of another, which is why both are renamed to the `generator:` namespace.

---

## Target System

Only the `blade` target has stubs and is implemented today. `livewire`, `inertia-vue`, and `inertia-react` are planned but not available, so there is no CLI flag to select a target yet — generation always uses `blade`.

| Target | Starter Kit | UI Framework | Status |
|--------|-------------|--------------|--------|
| `blade` | — | Mazer Bootstrap | ✅ Implemented |
| `livewire` | livewire-starter-kit | Flux UI + Tailwind | 🚧 Planned |
| `inertia-vue` | vue-starter-kit | shadcn-vue + Tailwind | 🚧 Planned |
| `inertia-react` | react-starter-kit | shadcn/ui + Tailwind | 🚧 Planned |

**Stub resolution order** (used internally, ready for future targets):
1. `stubs/{target}/{name}.stub`
2. `stubs/shared/{name}.stub` (shared across all targets)
3. `stubs/shared/api/{name}.stub` (API-specific shared)
4. `stubs/blade/{name}.stub` (fallback)

---

## Web UI Features

### Form Add-ons Section

Both the **Simple Generator** (`/simple-generators`) and **Full Generator** forms have an **Add-ons** section with checkboxes for optional features:

#### Soft Deletes

```
☐ Soft Deletes
  Add soft deletes to the model and migration
```

Checking this:

- Adds `use Illuminate\Database\Eloquent\SoftDeletes;` import statement at the top of the generated model
- Adds `use SoftDeletes;` trait declaration inside the model class body
- Adds `$table->softDeletes();` column to the generated migration (nullable timestamp)

**Generated model without soft deletes (`Product`):**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    protected $fillable = ['name'];

    protected function casts(): array
    {
        return [
            'name' => 'string',
            'created_at' => 'datetime:Y-m-d H:i:s',
            'updated_at' => 'datetime:Y-m-d H:i:s',
        ];
    }
}
```

**Generated model with soft deletes (`Post`):**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Post extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $table = 'posts';

    protected $fillable = ['title', 'slug', 'body'];

    protected function casts(): array
    {
        return [
            'title' => 'string',
            'slug' => 'string',
            'body' => 'string',
            'created_at' => 'datetime:Y-m-d H:i:s',
            'updated_at' => 'datetime:Y-m-d H:i:s',
        ];
    }
}
```

**Generated migration with soft deletes:**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(table: 'posts', callback: function (Blueprint $table): void {
            $table->id();
            $table->string('title')->nullable();
            $table->string('slug');
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(table: 'posts');
    }
};
```

**CLI equivalent:**
```bash
php artisan generator:crud Product --soft-deletes
```

#### Generate Tests

```
☐ Generate Tests
  Generate Pest feature tests
```

Checking this creates `tests/Feature/{ModelPlural}/{Model}Test.php` with Pest tests:

```
tests/Feature/Posts/PostTest.php
```

**Generated test file (`tests/Feature/Posts/PostTest.php`):**
```php
<?php

declare(strict_types=1);

namespace Tests\Feature\Posts;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(RefreshDatabase::class);

it('can list posts', function () {
    $post = Post::factory()->create();

    $response = $this->get('/posts');

    $response->assertOk();
});

it('can create a post', function () {
    $response = $this->post('/posts', [
        'title' => 'Test Post',
    ]);

    $response->assertCreated();
    $this->assertDatabaseHas('posts', [
        'title' => 'Test Post',
    ]);
});

it('validates required fields', function () {
    $response = $this->post('/posts', []);

    $response->assertSessionHasErrors(['title']);
});

it('can show a post', function () {
    $post = Post::factory()->create();

    $response = $this->get('/posts/'.$post->id);

    $response->assertOk();
});

it('can update a post', function () {
    $post = Post::factory()->create();

    $response = $this->put('/posts/'.$post->id, [
        'title' => 'Updated Post',
    ]);

    $response->assertOk();
    $this->assertDatabaseHas('posts', [
        'id' => $post->id,
        'title' => 'Updated Post',
    ]);
});

it('can delete a post', function () {
    $post = Post::factory()->create();

    $response = $this->delete('/posts/'.$post->id);

    $response->assertOk();
    $this->assertModelMissing($post);
});
```

**CLI equivalent:**
```bash
php artisan generator:crud Product --tests
```

### Per-Field Unique Validation

The **Unique** column checkbox appears in the table fields grid for each row:

| # | Field name | Column Type | Length | Input Type | Required | **Unique** | Action |
|---|------------|-------------|--------|------------|----------|------------|--------|
| 1 | email      | string      | 255    | email      | ☑       | **☐**     | ...    |

Checking Unique on a field adds `'unique:table_name,field_name'` to the generated form request's validation rules.

**Example:** Generated `StorePostRequest.php` with `slug` marked unique:
```php
<?php

namespace App\Http\Requests\Posts;

use Illuminate\Foundation\Http\FormRequest;

class StorePostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string'],
            'slug' => ['required', 'string', 'unique:posts,slug'],
            'body' => ['required', 'string'],
        ];
    }
}
```

**CLI equivalent:**
```bash
php artisan generator:crud User --fields=email:string:required:unique
```

---

## Stub Customization

Stubs are template files that the generator fills with content. All stubs live under the `stubs/` directory.

### Stub Resolution

When a generator requests a stub, it resolves in this order:

```
stubs/{target}/{name}.stub      → target-specific (e.g. stubs/blade/controllers/controller.stub)
stubs/shared/{name}.stub        → shared across all targets (e.g. stubs/shared/model.stub)
stubs/shared/api/{name}.stub    → API-specific shared (e.g. stubs/shared/api/resource.stub)
stubs/blade/{name}.stub         → fallback (e.g. stubs/blade/route.stub)
```

### Available Tokens

| Token | Source Method | Example Value | Phase 1 |
|-------|--------------|---------------|---------|
| `{{ modelName }}` | `setModelName()` | `Product` | ✅ |
| `{{ modelPluralKebab }}` | `pluralKebabCase()` | `products` | ✅ |
| `{{ modelSingularCamel }}` | `singularCamelCase()` | `product` | ✅ |
| `{{ modelPluralPascal }}` | `pluralPascalCase()` | `Products` | ✅ |
| `{{ modelSingularPascal }}` | `singularPascalCase()` | `Product` | ✅ |
| `{{ modelSingularSnake }}` | `singularSnakeCase()` | `product` | ✅ |
| `{{ modelPluralSnake }}` | `pluralSnakeCase()` | `products` | ✅ |
| `{{ namespace }}` | computed | `App\Models` | ✅ |
| `{{ fields }}` | from request | `'name', 'slug'` | ✅ |
| `{{ casts }}` | from column types | `'is_active' => 'boolean'` | ✅ |
| `{{ relations }}` | from foreignIds | `belongsTo()` method | ✅ |
| `{{ hasSoftDelete }}` | from `soft_delete` | `use SoftDeletes;` | ✅ |
| `{{ importSoftDelete }}` | from `soft_delete` | `use Illuminate\Database\Eloquent\SoftDeletes;` | ✅ |
| `{{ softDeleteColumn }}` | from `soft_delete` | `$table->softDeletes();` | ✅ |
| `{{ protectedHidden }}` | from password fields | `protected $hidden = [...]` | ✅ |
| `{{ tableNamePluralLowercase }}` | from model | `products` | ✅ |
| `{{ castImages }}` | from file inputs | cast code for images | ✅ |
| `{{ importCastImage }}` | from file inputs | image service import | ✅ |

**Token processing:** `GeneratorUtils::replaceStub()` automatically wraps token names with `{{ }}`. When passing tokens, use the bare name: `'modelName' => 'Product'` not `'{{ modelName }}' => 'Product'`.

### Creating Custom Stubs

To customize generated code, edit the `.stub` file and use `{{ tokenName }}` placeholders:

```blade
// stubs/shared/model.stub (excerpt)
class {{ modelName }} extends Model
{
    use HasFactory;
    {{ hasSoftDelete }}
    protected $table = '{{ pluralSnakeCase }}';
```

Any valid PHP code works in stubs — the generator does simple string replacement.

---

## File Conflict Detection

The generator checks for existing files before generating. Model/controller/migration conflicts, duplicate table names, and existing request, resource, seeder, factory, test, export, and view files are all rejected. The web UI returns a `403` response listing the conflicting files (the CLI prints the same errors and exits non-zero instead):

```json
[
    { "model": "The Product model already exists" },
    { "controller": "The ProductController already exists" }
]
```

This prevents accidentally overwriting existing code. To regenerate, delete the conflicting files first or choose a different model name.
