<div class="row mb-2">
    <div class="col-12 generator-sticky-header">
        <div class="row">
    {{-- model name --}}
    <div class="col-md-3">
        <div class="form-group">
            <label for="model" class="form-label mb-2">{{ __(key: 'Model') }}</label>
            <input type="text" name="model" id="model" class="form-control @error('model') is-invalid @enderror"
                placeholder="{{ __(key: 'Product') }}" value="{{ old(key: 'model') }}" autofocus required>
            <small
                class="text-secondary">{{ __(key: "Use '/' for generate a sub folder. e.g.: Main/Product.") }}</small>
            @error('model')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>
    {{-- end of model name --}}

    {{-- generate type --}}
    <div class="col-md-5">
        <p class="mb-2">{{ __(key: 'Generator Type') }}</p>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="generate_type" id="generate-type-1"
                value="{{ \EvdigiIna\Generator\Enums\GeneratorType::ALL->value }}" checked>
            <label class="form-check-label" for="generate-type-1">
                {{ __(key: 'All (Migration, Model, View, Controller, Route, & Request)') }}
            </label>
        </div>

        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="generate_type" id="generate-type-2"
                value="{{ \EvdigiIna\Generator\Enums\GeneratorType::ONLY_MODEL_AND_MIGRATION->value }}">
            <label class="form-check-label" for="generate-type-2">
                {{ __(key: 'Only Model & Migration') }}
            </label>
        </div>
    </div>
    {{-- end of generate type --}}

    {{-- generate variant --}}
    <div class="col-md-4">
        <p class="mb-2">{{ __(key: 'Generator Variant') }}</p>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="generate_variant" id="generate-variant-1"
                value="{{ \EvdigiIna\Generator\Enums\GeneratorVariant::DEFAULT->value }}" checked>
            <label class="form-check-label" for="generate-variant-1">
                {{ __(key: 'Default (full CRUD)') }}
            </label>
        </div>

        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="generate_variant" id="generate-varaint-2"
                value="{{ \EvdigiIna\Generator\Enums\GeneratorVariant::SINGLE_FORM->value }}">
            <label class="form-check-label" for="generate-varaint-2">
                {{ __(key: 'Single Form (only create or update)') }}
            </label>
        </div>
    </div>
    {{-- end of generate variant --}}

    <div class="col-md-12">
        <p class="mb-2">{{ __(key: 'Add-ons') }}
        </p>

        <div class="form-check form-check-inline align-top">
            <div class="checkbox">
                <input type="checkbox" class="form-check-input" id="generate-seeder" name="generate_seeder">
                <label class="form-check-label" for="generate-seeder">{{ __(key: 'Generate Seeder') }}</label>
            </div>
        </div>
        <div class="form-check form-check-inline align-top">
            <div class="checkbox">
                <input type="checkbox" class="form-check-input" id="generate-factory" name="generate_factory">
                <label class="form-check-label"
                    for="generate-factory">{{ __(key: 'Generate Factory') }}</label>
            </div>
        </div>
        <div class="form-check form-check-inline align-top"
            @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="Install 'composer require maatwebsite/excel' to enable this feature" @endif>
            <div class="checkbox">
                <input type="checkbox" class="form-check-input" id="generate-export" name="generate_export"
                    @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) disabled @endif>
                <label class="form-check-label" for="generate-export">
                    {{ __(key: 'Generate Export') }}

                    @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class))
                        <i class="bi bi-question-circle"></i>
                    @endif
                </label>
            </div>
        </div>
        <div class="form-check form-check-inline align-top"
            @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="Install 'composer require maatwebsite/excel' to enable this feature" @endif>
            <div class="checkbox">
                <label class="form-check-label mb-1" for="export-extension">{{ __(key: 'Export Format') }}</label>
                <select class="form-select form-select-sm" id="export-extension" name="export_extension"
                    @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) disabled @endif>
                    <option value="xlsx" @selected(old(key: 'export_extension', default: config(key: 'generator.export.extension', default: 'xlsx')) == 'xlsx')>xlsx</option>
                    <option value="xls" @selected(old(key: 'export_extension', default: config(key: 'generator.export.extension', default: 'xlsx')) == 'xls')>xls</option>
                    <option value="csv" @selected(old(key: 'export_extension', default: config(key: 'generator.export.extension', default: 'xlsx')) == 'csv')>csv</option>
                </select>
            </div>
        </div>
        <div class="form-check form-check-inline align-top">
            <div class="checkbox">
                <input type="checkbox" class="form-check-input" id="soft_delete" name="soft_delete" value="1">
                <label class="form-check-label" for="soft_delete">{{ __(key: 'Soft Deletes') }}</label>
            </div>
        </div>
        <div class="form-check form-check-inline align-top">
            <div class="checkbox">
                <input type="checkbox" class="form-check-input" id="generate_tests" name="generate_tests" value="1">
                <label class="form-check-label"
                    for="generate_tests">{{ __(key: 'Generate Tests') }}</label>
            </div>
        </div>
    </div>

    <div class="col-md-6 mt-3">
        <h6>{{ __(key: 'Table Fields') }}</h6>
    </div>

    <div class="col-md-6 mt-3">
        <div class="d-flex justify-content-end gap-2">
            @if (request()->boolean('test-matrix'))
                <button type="button" id="btn-test-matrix" class="btn btn-info">
                    <i class="bi bi-grid-3x3-gap"></i>
                    {{ __(key: 'Load Test Matrix') }}
                </button>
            @endif
            <button type="button" id="btn-add" class="btn btn-success">
                <i class="bi bi-plus-lg"></i>
                {{ __(key: 'Add') }}
            </button>
        </div>
        @if (request()->boolean('test-matrix'))
            <small class="d-block text-end text-muted mt-1">
                {{ __(key: 'Loads 46 sample fields covering every column/input combination and checks all add-ons for generator testing.') }}
            </small>
        @endif
    </div>
        </div>
    </div>

    {{-- table fields --}}
    <div class="col-md-12 generator-table-wrapper">
        <table class="table table-striped table-hover table-sm mb-0" id="tbl-field">
            <thead>
                <tr>
                    <th width="30">#</th>
                    <th>{{ __(key: 'Field name') }}</th>
                    <th>{{ __(key: 'Column Type') }}</th>
                    <th width="310">{{ __(key: 'Length') }}</th>
                    <th>{{ __(key: 'Input Type') }}</th>
                    <th>{{ __(key: 'Required') }}</th>
                    <th>{{ __(key: 'Unique') }}</th>
                    <th>{{ __(key: 'Action') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr draggable="true" ondragstart="dragStart()" ondragover="dragOver()" style="cursor: move;">
                    <td>1</td>
                    <td>
                        <div class="form-group">
                            <input type="text" name="fields[]" class="form-control"
                                placeholder="{{ __(key: 'Field Name') }}" required>
                        </div>
                    </td>
                    <td>
                        <div class="form-group">
                            <select name="column_types[]" class="form-select form-column-types" required>
                                <option value="" disabled selected>--{{ __(key: 'Select column type') }}--
                                </option>
                                @foreach (['string', 'text', 'char', 'tinyText', 'mediumText', 'longText', 'integer', 'tinyInteger', 'mediumInteger', 'bigInteger', 'decimal', 'double', 'float', 'boolean', 'date', 'time', 'year', 'dateTime', 'enum', 'foreignId'] as $type)
                                    <option value="{{ $type }}">{{ ucwords($type) }}</option>
                                @endforeach
                            </select>
                            <input type="hidden" name="select_options[]" class="form-option">
                            <input type="hidden" name="constrains[]" class="form-constrain">
                            <input type="hidden" name="foreign_ids[]" class="form-foreign-id">
                        </div>
                    </td>
                    <td>
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <input type="number" name="min_lengths[]" class="form-control form-min-lengths"
                                        min="0" placeholder="Min Length">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <input type="number" name="max_lengths[]" class="form-control form-max-lengths"
                                        min="0" placeholder="Max Length">
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <div class="form-group">
                            <select name="input_types[]" class="form-select form-input-types" required>
                                <option value="" disabled selected>-- {{ __(key: 'Select input type') }} --
                                </option>
                                <option value="" disabled>{{ __(key: 'Select the column type first') }}</option>
                            </select>
                        </div>
                        <input type="hidden" name="mimes[]" class="form-mimes">
                        <input type="hidden" name="file_types[]" class="form-file-types">
                        <input type="hidden" name="files_sizes[]" class="form-file-sizes">
                        <input type="hidden" name="steps[]" class="form-step" placeholder="step">
                    </td>
                    <td class="mt-0 pt-0">
                        <div class="form-check form-switch form-control-lg">
                            <input class="form-check-input switch-requireds" type="checkbox" id="switch-1"
                                name="requireds[]" checked>
                        </div>
                        <input type="hidden" name="default_values[]" class="form-default-value"
                            placeholder="{{ __(key: 'Default Value (optional)') }}">
                    </td>
                    <td>
                        <div class="form-check">
                            <input type="checkbox" name="uniques[]" class="form-check-input switch-uniques" value="1">
                        </div>
                    </td>
                    <td>
                        <button type="button" class="btn btn-outline-danger btn-sm btn-delete" disabled>
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    {{-- end of table fields --}}

    <h6 class="mt-3 section-menu">{{ __(key: 'Sidebar Menus') }}</h6>

    {{-- sidebar menu --}}
    <div class="col-md-6 section-menu">
        <div class="row">
            <div class="col-md-12">
                <div class="form-group">
                    <label for="select-header">{{ __(key: 'Header') }}</label>
                    <select name="header" id="select-header" class="form-select" required>
                        <option value="" disabled selected>-- {{ __(key: 'Select header') }} --</option>
                        <option value="new">{{ __(key: 'Create a New Header') }}</option>
                        @foreach (config('generator.sidebars') as $keySidebar => $header)
                            <option value="{{ $keySidebar }}">{{ $header['header'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6 section-menu">
        <div class="row">
            <div class="col-md-12">
                <div class="form-group" id="input-menu">
                    <label for="select-menu">{{ __(key: 'Menu') }}</label>
                    <select name="menu" id="select-menu" class="form-select" required disabled>
                        <option value="" disabled selected>-- {{ __(key: 'Choose the header first') }} --
                        </option>
                    </select>
                    <small id="helper-text-menu"></small>
                </div>
            </div>
        </div>
    </div>
    {{-- end of sidebar menu --}}

    <div id="col-new-menu" class="section-menu" style="display: none;"></div>
</div>
