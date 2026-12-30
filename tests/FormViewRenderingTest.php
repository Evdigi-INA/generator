<?php

namespace Tests;

use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\Views\CreateViewGenerator;
use EvdigiIna\Generator\Generators\Views\EditViewGenerator;
use EvdigiIna\Generator\Generators\Views\FormViewGenerator;
use EvdigiIna\Generator\Generators\Views\IndexViewGenerator;
use EvdigiIna\Generator\Generators\Views\ShowViewGenerator;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorCoverageTestHelpers;

class FormViewRenderingTest extends TestCase
{
    use GeneratorCoverageTestHelpers;

    #[Test]
    public function it_generates_raw_values_for_week_month_and_color_inputs(): void
    {
        $factoryPath = base_path('database/factories/ScheduleFactory.php');

        try {
            (new FactoryGenerator)->generate([
                'model' => 'Schedule',
                'fields' => ['start_week', 'start_month', 'theme'],
                'column_types' => ['char', 'char', 'char'],
                'input_types' => ['week', 'month', 'color'],
                'requireds' => ['yes', 'yes', 'yes'],
                'uniques' => [null, null, null],
                'constrains' => [null, null, null],
                'generate_factory' => true,
            ]);

            $factory = $this->readFile($factoryPath);
            $this->assertStringNotContainsString("'start_week' => \$this->faker->word()", $factory);
            $this->assertStringContainsString("'start_week' => \$this->faker->date('Y-\\WW')", $factory);
            $this->assertDoesNotMatchRegularExpression("/'start_week' => '\\d{4}-W\\d{2}'/", $factory);
            $this->assertStringContainsString("'start_month' => \$this->faker->date('Y-m')", $factory);
            $this->assertStringContainsString("'theme' => \$this->faker->hexColor()", $factory);
        } finally {
            @unlink($factoryPath);
        }
    }

    #[Test]
    public function it_renders_a_default_value_as_a_single_fallback(): void
    {
        $name = 'DefaultForm'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['status'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'requireds' => ['no'],
                'select_options' => [''],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => ['draft'],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString("?? 'draft'", $contents);
            $this->assertStringNotContainsString('? {{ $', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_reads_the_model_value_through_old_and_the_nullsafe_operator(): void
    {
        $name = 'ValueForm'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $model = str($name)->snake()->toString();
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => $model,
                'fields' => ['title', 'released_at', 'status'],
                'column_types' => ['string', 'date', 'string'],
                'input_types' => ['text', 'date', 'text'],
                'requireds' => ['no', 'no', 'no'],
                'select_options' => [null, null, null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null, null, 'draft'],
            ]);

            $contents = $this->readFile($viewFile);
            $key = str($name)->camel()->toString();

            // A plain read leans on the coalesce, which is what silences the missing model
            // variable on the create view.
            $this->assertStringContainsString("old(key: 'title', default: \$".$key."?->title ?? '')", $contents);
            $this->assertStringContainsString("old(key: 'status', default: \$".$key."?->status ?? 'draft')", $contents);

            // A read that ends in a method call cannot use the coalesce for that, so it is
            // guarded by isset() instead.
            $this->assertStringContainsString("old(key: 'released_at', default: isset(\$".$key.') ? $'.$key."?->released_at?->format('Y-m-d') : '')", $contents);
            $this->assertStringNotContainsString("released_at?->format('Y-m-d') ??", $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_char_week_and_month_inputs_as_raw_values_in_the_form(): void
    {
        $name = 'WeekForm'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['week_char', 'month_char'],
                'column_types' => ['char', 'char'],
                'input_types' => ['week', 'month'],
                'requireds' => ['yes', 'yes'],
                'select_options' => [null, null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null, null],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString('$'.str($name)->camel()->toString().'?->week_char', $contents);
            $this->assertStringNotContainsString('week_char?->format', $contents);
            $this->assertStringNotContainsString('month_char?->format', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_marks_select_options_and_radios_with_the_blade_directives(): void
    {
        $name = 'SelectForm'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $key = str($name)->camel()->toString();
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['status_enum', 'year_end', 'flag_select', 'user_id', 'grade_radio', 'level_datalist'],
                'column_types' => ['enum', 'year', 'boolean', 'foreignId', 'enum', 'enum'],
                'input_types' => ['select', 'select', 'select', 'select', 'radio', 'datalist'],
                'requireds' => ['no', 'no', 'no', 'no', 'no', 'no'],
                'select_options' => ['draft|published', null, null, null, 'a|b', 'x|y'],
                'constrains' => [null, null, null, 'User', null, null],
                'min_lengths' => [null, null, null, null, null, null],
                'max_lengths' => [null, null, null, null, null, null],
                'default_values' => [null, null, null, null, null, null],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString("@selected(old(key: 'status_enum', default: \$".$key."?->status_enum?->value ?? '') == 'draft')", $contents);
            $this->assertStringContainsString("@selected(old(key: 'year_end', default: \$".$key."?->year_end ?? '') == \$year)", $contents);
            $this->assertStringContainsString("@selected(old(key: 'flag_select', default: \$".$key."?->flag_select ?? '') == 1)", $contents);
            $this->assertStringContainsString("@selected(old(key: 'user_id', default: \$".$key."?->user_id ?? '') == \$user?->id)", $contents);
            $this->assertStringContainsString("@checked(old(key: 'grade_radio', default: \$".$key."?->grade_radio?->value ?? '') == 'a')", $contents);
            $this->assertStringContainsString('$'.$key.'?->level_datalist?->value', $contents);
            $this->assertStringContainsString("@selected(old(key: 'level_datalist', default: \$".$key."?->level_datalist?->value ?? '') == 'x')", $contents);

            // The ternary form must be gone.
            $this->assertStringNotContainsString("? 'selected'", $contents);
            $this->assertStringNotContainsString("? 'checked'", $contents);
            $this->assertStringNotContainsString('isset(\$'.$key.')', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_radio_options_inline(): void
    {
        $name = 'RadioInline'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['status_radio', 'flag_radio'],
                'column_types' => ['enum', 'boolean'],
                'input_types' => ['radio', 'radio'],
                'requireds' => ['yes', 'no'],
                'select_options' => ['a|b|c', null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null, null],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString('form-check form-check-inline', $contents);
            $this->assertStringContainsString('<p class="mb-1">', $contents);
            $this->assertStringNotContainsString('form-check mb-2', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_includes_a_live_image_preview_script_when_the_form_has_an_image_input(): void
    {
        $name = 'ImgPrev'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $createFile = resource_path("views/$plural/create.blade.php");
        $editFile = resource_path("views/$plural/edit.blade.php");
        $formFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new CreateViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'input_types' => ['file', 'text'],
                'file_types' => ['image', null],
                'generate_variant' => 'full',
            ]);
            (new EditViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'input_types' => ['file', 'text'],
                'file_types' => ['image', null],
            ]);
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image'],
                'column_types' => ['string'],
                'input_types' => ['file'],
                'file_types' => ['image'],
                'requireds' => ['yes'],
                'select_options' => [null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null],
            ]);

            $create = $this->readFile($createFile);
            $edit = $this->readFile($editFile);
            $form = $this->readFile($formFile);

            $this->assertStringContainsString('data-preview-for', $form);
            $this->assertStringContainsString('FileReader', $create);
            $this->assertStringContainsString('data-preview-for', $create);
            $this->assertStringContainsString('FileReader', $edit);
        } finally {
            @unlink($createFile);
            @unlink($editFile);
            @unlink($formFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_a_download_link_for_non_image_files(): void
    {
        $name = 'DocFile'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $formFile = resource_path("views/$plural/include/form.blade.php");
        $showFile = resource_path("views/$plural/show.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image', 'document_file'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'mimes'],
                'mimes' => [null, 'pdf,docx'],
                'requireds' => ['yes', 'yes'],
                'select_options' => [null, null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null, null],
            ]);

            (new ShowViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image', 'document_file'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'mimes'],
            ]);

            $form = $this->readFile($formFile);
            $show = $this->readFile($showFile);

            $this->assertStringContainsString('photo_image ??', $form);
            $this->assertStringContainsString('accept="image/*"', $form);
            $this->assertStringContainsString('document_file', $form);
            $this->assertStringContainsString('col-md-6 mb-3', $form);
            $this->assertStringContainsString('accept=".pdf,.docx"', $form);
            $this->assertStringContainsString("__(key: 'Current File')", $form);
            $this->assertStringNotContainsString('$'.str($name)->camel()->toString().'?->document_file ??', $form);
            $this->assertStringContainsString('bi-file-earmark-arrow-down', $show);
            $this->assertStringContainsString("__(key: 'View current file')", $show);
            $this->assertStringNotContainsString('basename($', $show);
            $this->assertStringContainsString('bi-arrow-left', $show);
            $this->assertStringContainsString(".edit', parameters: $".str($name)->camel()->toString(), $show);
            $this->assertStringContainsString('bi-pencil', $show);
        } finally {
            @unlink($formFile);
            @unlink($showFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_a_bootstrap_breadcrumb_on_the_simple_views(): void
    {
        $name = 'SimpleCrumb'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $indexFile = resource_path("views/$plural/index.blade.php");
        $createFile = resource_path("views/$plural/create.blade.php");
        $editFile = resource_path("views/$plural/edit.blade.php");
        $request = [
            'model' => str($name)->snake()->toString(),
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'file_types' => [null],
            'requireds' => ['yes'],
            'select_options' => [null],
            'generate_variant' => 'default',
            'is_simple_generator' => 1,
        ];

        try {
            (new IndexViewGenerator)->generate($request);
            (new CreateViewGenerator)->generate($request);
            (new EditViewGenerator)->generate($request);

            $index = $this->readFile($indexFile);
            $create = $this->readFile($createFile);
            $edit = $this->readFile($editFile);

            $this->assertStringContainsString('<nav aria-label="breadcrumb">', $index);
            $this->assertStringContainsString('<ol class="breadcrumb">', $index);
            $this->assertStringContainsString('class="breadcrumb-item active" aria-current="page"', $index);
            $this->assertStringContainsString('<nav aria-label="breadcrumb">', $create);
            $this->assertStringContainsString("route(name: '{$plural}.index')", $create);
            $singularCamelCase = str($name)->camel()->toString();

            $this->assertStringContainsString("route(name: '{$plural}.show', parameters: \$".$singularCamelCase.'->id)', $edit);
            $this->assertStringContainsString('{{ $'.$singularCamelCase.'->id }}', $edit);
        } finally {
            @unlink($indexFile);
            @unlink($createFile);
            @unlink($editFile);
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_breadcrumbs_with_the_record_id_on_the_full_version_edit_and_show_views(): void
    {
        $name = 'FullCrumb'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $singularCamelCase = str($name)->camel()->toString();
        $editFile = resource_path("views/$plural/edit.blade.php");
        $showFile = resource_path("views/$plural/show.blade.php");
        $request = [
            'model' => str($name)->snake()->toString(),
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'file_types' => [null],
            'requireds' => ['yes'],
            'select_options' => [null],
            'generate_variant' => 'default',
        ];

        try {
            (new EditViewGenerator)->generate($request);
            (new ShowViewGenerator)->generate($request);

            $edit = $this->readFile($editFile);
            $show = $this->readFile($showFile);

            $this->assertStringContainsString("__(key: 'Home')", $edit);
            $this->assertStringContainsString('route(name: \''.$plural.'.show\', parameters: $'.$singularCamelCase.'->id)', $edit);
            $this->assertStringContainsString('{{ $'.$singularCamelCase.'->id }}', $edit);
            $this->assertStringContainsString('{{ $'.$singularCamelCase.'->id }}', $show);
            $this->assertStringNotContainsString("__(key: 'Detail')", $show);
            $this->assertStringNotContainsString("__(key: 'Dashboard')", $edit.$show);
        } finally {
            @unlink($editFile);
            @unlink($showFile);
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_a_download_button_for_a_non_image_file_column_in_the_index_view(): void
    {
        $name = 'IndexFile'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $indexFile = resource_path("views/$plural/index.blade.php");

        try {
            (new IndexViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image', 'document_file'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'mimes'],
            ]);

            $index = $this->readFile($indexFile);

            $this->assertStringContainsString('bi-file-earmark-arrow-down', $index);
            $this->assertStringContainsString('btn btn-outline-primary btn-sm', $index);
            $this->assertStringContainsString('avatar', $index);
            $this->assertStringContainsString('if (!data)', $index);
        } finally {
            @unlink($indexFile);
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_keeps_a_field_name_ending_in_s_for_a_range_input(): void
    {
        $name = 'RangeKeep'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['tiga_belas'],
                'column_types' => ['integer'],
                'input_types' => ['range'],
                'requireds' => ['yes'],
                'select_options' => [null],
                'min_lengths' => ['1'],
                'max_lengths' => ['100'],
                'steps' => ['1'],
                'default_values' => [null],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString('name="tiga_belas"', $contents);
            $this->assertStringNotContainsString('name="tiga_bela"', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_labels_a_foreign_key_column_after_the_column_not_the_related_model(): void
    {
        $name = 'Editor'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $indexFile = resource_path("views/$plural/index.blade.php");
        $showFile = resource_path("views/$plural/show.blade.php");

        $request = [
            'model' => str($name)->snake()->toString(),
            'fields' => ['title', 'created_by_id', 'updated_by_id'],
            'column_types' => ['string', 'foreignId', 'foreignId'],
            'input_types' => ['text', 'select', 'select'],
            'constrains' => [null, 'User', 'User'],
            'foreign_ids' => [null, null, null],
            'requireds' => ['yes', 'yes', 'no'],
            'select_options' => [null, null, null],
            'min_lengths' => [],
            'max_lengths' => [],
            'default_values' => [null, null, null],
        ];

        try {
            (new IndexViewGenerator)->generate($request);
            (new ShowViewGenerator)->generate($request);

            $index = $this->readFile($indexFile);
            $show = $this->readFile($showFile);

            // Two foreign keys to the same table must not render two columns labelled "User".
            $this->assertSame(2, substr_count($index, "__(key: 'Created By')") + substr_count($index, "__(key: 'Updated By')"));
            $this->assertStringNotContainsString("__(key: 'User')", $index);
            $this->assertSame(1, substr_count($show, "key: 'Created By'"));
            $this->assertSame(1, substr_count($show, "key: 'Updated By'"));
            $this->assertStringNotContainsString("key: 'User'", $show);

            // A nullable relation must read through the nullsafe operator, not a ternary.
            $this->assertStringContainsString("->createdBy?->name ?? ''", $show);
            $this->assertStringContainsString("->updatedBy?->name ?? ''", $show);
            $this->assertStringNotContainsString('->createdBy ? ', $show);
        } finally {
            @unlink($indexFile);
            @unlink($showFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_generates_hidden_values_fixed_show_titles_and_a_single_select_class(): void
    {
        $name = 'HiddenSecret'.random_int(10000, 99999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $formFile = resource_path("views/$plural/include/form.blade.php");
        $showFile = resource_path("views/$plural/show.blade.php");
        $modelCamel = GeneratorUtils::singularCamelCase(string: str($name)->snake()->toString());

        $request = [
            'model' => str($name)->snake()->toString(),
            'is_simple_generator' => true,
            'fields' => ['token', 'status', 'document'],
            'column_types' => ['string', 'enum', 'file'],
            'input_types' => ['hidden', 'select', 'file'],
            'requireds' => ['no', 'no', 'no'],
            'select_options' => [null, 'a|b', null],
            'constrains' => [null, null, null],
            'min_lengths' => [null, null, null],
            'max_lengths' => [null, null, null],
            'default_values' => [null, null, null],
        ];

        try {
            (new FormViewGenerator)->generate($request);
            (new ShowViewGenerator)->generate($request);

            $form = $this->readFile($formFile);
            $show = $this->readFile($showFile);

            $this->assertStringContainsString("value=\"{{ old(key: 'token', default: \${$modelCamel}?->token ?? '') }}\"", $form);
            $this->assertStringNotContainsString('id="status" class="form-control"', $form);
            $this->assertStringContainsString('class="form-select', $form);
            $this->assertStringContainsString("default: 'Laravel') }}</title>", $show);
            $this->assertStringNotContainsString('}}}</title>', $show);
            $this->assertStringContainsString("getRawOriginal('document')", $show);
            $this->assertStringNotContainsString('@isset(', $show);
        } finally {
            @unlink($formFile);
            @unlink($showFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_adds_a_show_hide_toggle_to_generated_password_inputs(): void
    {
        $name = 'PasswordToggle'.random_int(10000, 99999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $formFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['secret'],
                'column_types' => ['string'],
                'input_types' => ['password'],
                'requireds' => ['yes'],
                'select_options' => [null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null],
            ]);

            $contents = $this->readFile($formFile);

            $this->assertSame(2, substr_count($contents, 'type="password"'));
            $this->assertSame(2, substr_count($contents, 'aria-label="Show password"'));
            $this->assertStringContainsString('bi bi-eye', $contents);
            $this->assertStringContainsString("input.type=show?'text':'password'", $contents);
            $this->assertStringContainsString('form-control pe-5', $contents);
        } finally {
            @unlink($formFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }
}
