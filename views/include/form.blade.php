<div class="row mb-2">
    <div class="col-12 generator-sticky-header">
        <div class="row">
    {{-- model name --}}
    <div class="col-12 col-md-3">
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
    <div class="col-12 col-md-3">
        <p class="mb-2">{{ __(key: 'Generator Type') }}</p>
        <div class="form-check">
            <input class="form-check-input" type="radio" name="generate_type" id="generate-type-1"
                value="{{ \EvdigiIna\Generator\Enums\GeneratorType::ALL->value }}" checked>
            <label class="form-check-label" for="generate-type-1">
                {{ __(key: 'All') }}
                <i class="bi bi-question-circle text-secondary ms-1" data-bs-toggle="tooltip" data-bs-placement="top"
                    data-bs-title="(Migration, Model, View, Controller, Route, & Request)"></i>
            </label>
        </div>

        <div class="form-check">
            <input class="form-check-input" type="radio" name="generate_type" id="generate-type-2"
                value="{{ \EvdigiIna\Generator\Enums\GeneratorType::ONLY_MODEL_AND_MIGRATION->value }}">
            <label class="form-check-label" for="generate-type-2">
                {{ __(key: 'Only Model & Migration') }}
            </label>
        </div>
    </div>
    {{-- end of generate type --}}

    {{-- generate variant --}}
    <div class="col-12 col-md-3">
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

    @include('generator::include.table-type')

    @include('generator::include.add-ons')
    <div class="col-md-6 mt-3 d-flex align-items-center">
        <h6 class="mb-0">{{ __(key: 'Table Fields') }}</h6>
    </div>

    <div class="col-md-6 mt-3 d-flex align-items-center">
        <div class="d-flex justify-content-end w-100 gap-2">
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
    </div>
    @if (request()->boolean('test-matrix'))
        <div class="col-12 mt-1">
            <small class="d-block text-end text-muted">
                {{ __(key: 'Loads 46 sample fields covering every column/input combination and checks all add-ons for generator testing.') }}
            </small>
        </div>
    @endif
        </div>
    </div>

    @include('generator::include.table-fields')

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
