<!-- Shared Add-ons block for the generator forms (full, API, simple). -->
<div class="col-md-12">
    <p class="mb-2">{{ __(key: 'Add-ons') }}
    </p>

    <div class="row g-3">
        {{-- Row 1: Seeder | Enum | Tests | Export --}}
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="form-check mb-0">
                <input type="checkbox" class="form-check-input" id="generate-seeder" name="generate_seeder">
                <label class="form-check-label" for="generate-seeder">{{ __(key: 'Generate Seeder') }}</label>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="form-check mb-0">
                <input type="checkbox" class="form-check-input" id="generate-enum" name="generate_enum" value="on">
                <label class="form-check-label" for="generate-enum">{{ __(key: 'Generate Enum') }}</label>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="form-check mb-0">
                <input type="checkbox" class="form-check-input" id="generate_tests" name="generate_tests" value="1">
                <label class="form-check-label" for="generate_tests">{{ __(key: 'Generate Tests') }}</label>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="form-check mb-0"
                @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="Install 'composer require maatwebsite/excel' to enable this feature" @endif>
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

        @unless($hideIndexType ?? false)
            {{-- Row (web/simple only): Index Type label --}}
            <div class="col-12 col-sm-6 col-lg-3">
                <span class="form-check-label">{{ __(key: 'Index Type') }}</span>
            </div>
        @endunless

        {{-- Row 2: Factory | Soft Deletes | Import | export extension radios --}}
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="form-check mb-0">
                <input type="checkbox" class="form-check-input" id="generate-factory" name="generate_factory">
                <label class="form-check-label" for="generate-factory">{{ __(key: 'Generate Factory') }}</label>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="form-check mb-0">
                <input type="checkbox" class="form-check-input" id="soft_delete" name="soft_delete" value="1">
                <label class="form-check-label" for="soft_delete">{{ __(key: 'Soft Deletes') }}</label>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-lg-3">
            <div class="form-check mb-0"
                @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="Install 'composer require maatwebsite/excel' to enable this feature" @endif>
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
        <div class="col-12 col-sm-6 col-lg-3"
            @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) data-bs-toggle="tooltip" data-bs-placement="top" data-bs-title="Install 'composer require maatwebsite/excel' to enable this feature" @endif>
            <div class="d-flex align-items-center gap-3 flex-nowrap">
                @foreach (['xlsx', 'xls', 'csv'] as $extension)
                    <div class="form-check form-check-inline mb-0">
                        <input class="form-check-input" type="radio" name="export_extension"
                            id="export-extension-{{ $extension }}" value="{{ $extension }}"
                            @checked(old(key: 'export_extension', default: config(key: 'generator.export.extension', default: 'xlsx')) == $extension)
                            @if (!class_exists(class: \Maatwebsite\Excel\ExcelServiceProvider::class)) disabled @endif>
                        <label class="form-check-label text-nowrap" for="export-extension-{{ $extension }}">
                            {{ $extension }}
                        </label>
                    </div>
                @endforeach
            </div>
        </div>

        @unless($hideIndexType ?? false)
            <div class="col-12 col-sm-6 col-lg-3">
                <div class="d-flex align-items-center gap-3 flex-nowrap">
                    <div class="form-check form-check-inline mb-0">
                        <input class="form-check-input" type="radio" name="index_type" id="index-type-datatables"
                            value="datatables" @checked(old(key: 'index_type', default: 'datatables') == 'datatables')>
                        <label class="form-check-label text-nowrap" for="index-type-datatables">DataTables</label>
                    </div>
                    <div class="form-check form-check-inline mb-0">
                        <input class="form-check-input" type="radio" name="index_type" id="index-type-pagination"
                            value="pagination" @checked(old(key: 'index_type', default: 'datatables') == 'pagination')>
                        <label class="form-check-label text-nowrap" for="index-type-pagination">Pagination</label>
                    </div>
                </div>
            </div>
        @endunless
    </div>

    {{-- Preset upload is temporarily hidden. --}}
    {{-- <div class="form-check form-check-inline align-top">
        <div class="checkbox">
            <input type="file" class="form-control form-control-sm" id="preset-file" name="preset" accept=".json">
            <label class="form-check-label" for="preset-file">{{ __(key: 'Preset (JSON)') }}</label>
        </div>
    </div> --}}
</div>
