<!-- Shared Add-ons block for the generator forms (full, API, simple). -->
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
    <div class="form-check form-check-inline align-top"
        @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="Install 'composer require maatwebsite/excel' to enable this feature" @endif>
        <div class="checkbox">
            <input type="checkbox" class="form-check-input" id="generate-import" name="generate_import"
                @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) disabled @endif>
            <label class="form-check-label" for="generate-import">
                {{ __(key: 'Generate Import') }}

                @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class))
                    <i class="bi bi-question-circle"></i>
                @endif
            </label>
        </div>
    </div>
    <div class="form-check form-check-inline align-top">
        <div class="checkbox">
            <label class="form-check-label mb-1" for="index-type">{{ __(key: 'Index Type') }}</label>
            <select class="form-select form-select-sm" id="index-type" name="index_type">
                <option value="datatables" @selected(old(key: 'index_type', default: 'datatables') == 'datatables')>DataTables</option>
                <option value="pagination" @selected(old(key: 'index_type', default: 'datatables') == 'pagination')>Pagination</option>
            </select>
        </div>
    </div>
    <div class="form-check form-check-inline align-top">
        <div class="checkbox">
            <input type="checkbox" class="form-check-input" id="generate-enum" name="generate_enum" value="on">
            <label class="form-check-label" for="generate-enum">
                {{ __(key: 'Generate Enum') }}
            </label>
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
    <div class="form-check form-check-inline align-top">
        <div class="checkbox">
            <input type="file" class="form-control form-control-sm" id="preset-file" name="preset" accept=".json">
            <label class="form-check-label" for="preset-file">{{ __(key: 'Preset (JSON)') }}</label>
        </div>
    </div>
</div>
