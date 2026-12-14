<script>
    /**
     * Dev testing helper for the generator form.
     *
     * Only loaded when the create page is opened with `?test-matrix=1`.
     * Fills the table with one row per representative Column Type x Input Type
     * combination by driving the same change handlers a user would trigger,
     * so the JS column->input mapping is exercised for real.
     *
     * Row flow per entry: click #btn-add -> set column type + trigger change ->
     * set input type + trigger change -> fill extras (enum options, constrain,
     * file type + mimes, range min/max). Run sequentially with small delays so
     * the DOM settles between rows.
     */
    /**
     * Batch A: string-ish columns (string/char/text family) x every valid
     * input, plus enum / boolean / year / foreignId x every valid input.
     * Generate as one model (e.g. MatrixA) to exercise all of these paths.
     */
    const GENERATOR_TEST_MATRIX_A = [
        { field: 'name_text', column: 'string', input: 'text' },
        { field: 'name_textarea', column: 'string', input: 'textarea' },
        { field: 'email_address', column: 'string', input: 'email', unique: true },
        { field: 'phone_tel', column: 'string', input: 'tel' },
        { field: 'secret_password', column: 'string', input: 'password' },
        { field: 'website_url', column: 'string', input: 'url' },
        { field: 'keyword_search', column: 'string', input: 'search' },
        { field: 'photo_image', column: 'string', input: 'file', fileType: 'image', fileSize: 2048 },
        { field: 'document_file', column: 'string', input: 'file', fileType: 'mimes', mimes: 'pdf,docx', fileSize: 1024 },
        { field: 'token_hidden', column: 'string', input: 'hidden' },
        { field: 'skipped_noinput', column: 'string', input: 'no-input' },
        { field: 'bio_text', column: 'text', input: 'textarea' },
        { field: 'bio_text_single', column: 'text', input: 'text' },
        { field: 'code_char', column: 'char', input: 'text', maxLength: 10 },
        { field: 'color_char', column: 'char', input: 'color' },
        { field: 'week_char', column: 'char', input: 'week' },
        { field: 'month_char', column: 'char', input: 'month' },
        { field: 'excerpt_tiny', column: 'tinyText', input: 'textarea' },
        { field: 'content_medium', column: 'mediumText', input: 'textarea' },
        { field: 'body_long', column: 'longText', input: 'textarea' },
        { field: 'status_select', column: 'enum', input: 'select', options: 'draft|published|archived' },
        { field: 'status_radio', column: 'enum', input: 'radio', options: 'a|b|c' },
        { field: 'status_datalist', column: 'enum', input: 'datalist', options: 'x|y|z' },
        { field: 'flag_select', column: 'boolean', input: 'select' },
        { field: 'flag_radio', column: 'boolean', input: 'radio' },
        { field: 'flag_datalist', column: 'boolean', input: 'datalist' },
        { field: 'graduation_select', column: 'year', input: 'select' },
        { field: 'intake_datalist', column: 'year', input: 'datalist' },
        { field: 'user_select', column: 'foreignId', input: 'select', constrain: 'User', onUpdate: '1', onDelete: '1' },
        { field: 'editor_datalist', column: 'foreignId', input: 'datalist', constrain: 'User', onUpdate: '0', onDelete: '3' },
    ]

    /**
     * Batch B: numeric columns x every valid input, plus date / time /
     * dateTime columns x every valid input. Generate as a second model
     * (e.g. MatrixB) to keep each generated table at a sane size.
     */
    const GENERATOR_TEST_MATRIX_B = [
        { field: 'qty_number', column: 'integer', input: 'number' },
        { field: 'qty_range', column: 'integer', input: 'range', minLength: 1, maxLength: 100, step: 5 },
        { field: 'qty_hidden', column: 'integer', input: 'hidden' },
        { field: 'qty_skip', column: 'integer', input: 'no-input' },
        { field: 'stock_tiny', column: 'tinyInteger', input: 'number' },
        { field: 'stock_range', column: 'tinyInteger', input: 'range', minLength: 0, maxLength: 10, step: 1 },
        { field: 'rank_medium', column: 'mediumInteger', input: 'number' },
        { field: 'views_big', column: 'bigInteger', input: 'number' },
        { field: 'price_decimal', column: 'decimal', input: 'number' },
        { field: 'score_double', column: 'double', input: 'number' },
        { field: 'rating_float', column: 'float', input: 'number' },
        { field: 'ratio_hidden', column: 'float', input: 'hidden' },
        { field: 'born_date', column: 'date', input: 'date' },
        { field: 'born_month', column: 'date', input: 'month' },
        { field: 'alarm_time', column: 'time', input: 'time' },
        { field: 'event_at', column: 'dateTime', input: 'datetime-local' },
    ]

    const GENERATOR_TEST_MATRIX = [...GENERATOR_TEST_MATRIX_A, ...GENERATOR_TEST_MATRIX_B]

    const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

    async function fillGeneratorTestMatrixRow(entry, index) {
        // The form always ships with one empty template row: reuse it for
        // the first entry, only append new rows for the rest.
        if (index > 0) {
            $('#btn-add').trigger('click')
            await wait(60)
        }

        const row = $('#tbl-field tbody tr').eq(index)
        if (row.length === 0) {
            return
        }

        row.find('input[name="fields[]"]').val(entry.field)

        const columnSelect = row.find('.form-column-types')
        columnSelect.val(entry.column).trigger('change')
        await wait(60)

        const inputSelect = row.find('.form-input-types')
        if (inputSelect.find(`option[value="${entry.input}"]`).length === 0) {
            // eslint-disable-next-line no-console
            console.warn(`[test-matrix] input "${entry.input}" not available for column "${entry.column}"`)
            return
        }
        inputSelect.val(entry.input).trigger('change')
        await wait(60)

        if (entry.options !== undefined) {
            row.find('input[name="select_options[]"]').val(entry.options)
        }

        if (entry.constrain !== undefined) {
            row.find('input[name="constrains[]"]').val(entry.constrain)
        }

        if (entry.onUpdate !== undefined) {
            row.find('select[name="on_update_foreign[]"]').val(entry.onUpdate)
        }

        if (entry.onDelete !== undefined) {
            row.find('select[name="on_delete_foreign[]"]').val(entry.onDelete)
        }

        if (entry.fileType !== undefined) {
            const fileTypeSelect = row.find('.file-types')
            fileTypeSelect.val(entry.fileType).trigger('change')
            await wait(60)
        }

        if (entry.mimes !== undefined) {
            row.find('input[name="mimes[]"]').val(entry.mimes)
        }

        if (entry.fileSize !== undefined) {
            row.find('input[name="files_sizes[]"]').val(entry.fileSize)
        }

        if (entry.minLength !== undefined) {
            row.find('.form-min-lengths').val(entry.minLength)
        }

        if (entry.maxLength !== undefined) {
            row.find('.form-max-lengths').val(entry.maxLength)
        }

        if (entry.step !== undefined) {
            row.find('input[name="steps[]"]').val(entry.step)
        }

        if (entry.unique === true) {
            row.find('input[name="uniques[]"]').prop('checked', true)
        }
    }

    async function loadGeneratorTestMatrix(matrix, buttonId) {
        const button = $(`#${buttonId}`)
        button.prop('disabled', true).text('Loading matrix...')

        // Check every available add-on so the full output is exercised.
        $('#generate-seeder:not(:disabled)').prop('checked', true)
        $('#generate-enum:not(:disabled)').prop('checked', true)
        $('#generate-factory').prop('checked', true)
        $('#generate-export:not(:disabled)').prop('checked', true)
        $('#generate-import:not(:disabled)').prop('checked', true)
        $('#soft_delete').prop('checked', true)
        $('#generate_tests').prop('checked', true)

        // .prop('checked') does not fire a change event, so sync the export
        // format radios manually after enabling Generate Export.
        if (typeof toggleExportFormatRadios === 'function') {
            toggleExportFormatRadios()
        }

        // Fill the existing template row first, then add the rest.
        for (const [index, entry] of matrix.entries()) {
            // eslint-disable-next-line no-await-in-loop
            await fillGeneratorTestMatrixRow(entry, index)
        }

        generateNo()
        button.prop('disabled', false).text('Reload Test Matrix')
    }

    $(document).on('click', '#btn-test-matrix', function() {
        loadGeneratorTestMatrix(GENERATOR_TEST_MATRIX, 'btn-test-matrix')
    })
</script>
