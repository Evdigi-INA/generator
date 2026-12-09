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
