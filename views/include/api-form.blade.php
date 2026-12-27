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

            <input type="hidden" name="generate_variant" id="generate-type-1" value="api">

            {{-- generate type --}}
            <div class="col-md-5">
                <p class="mb-2">{{ __(key: 'Generate Type') }}</p>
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

    <div id="col-new-menu" style="display: none;"></div>
</div>
