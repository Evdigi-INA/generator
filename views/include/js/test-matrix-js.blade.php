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
    const GENERATOR_TEST_MATRIX = [
        { field: 'name', column: 'string', input: 'text' },
        { field: 'bio', column: 'text', input: 'textarea' },
        { field: 'code', column: 'char', input: 'text', maxLength: 10 },
        { field: 'excerpt', column: 'tinyText', input: 'textarea' },
        { field: 'content', column: 'mediumText', input: 'textarea' },
        { field: 'body', column: 'longText', input: 'textarea' },
        { field: 'email_address', column: 'string', input: 'email', unique: true },
        { field: 'phone', column: 'string', input: 'tel' },
        { field: 'password', column: 'string', input: 'password' },
        { field: 'website', column: 'string', input: 'url' },
        { field: 'keyword', column: 'string', input: 'search' },
        { field: 'token', column: 'string', input: 'hidden' },
        { field: 'published_at', column: 'dateTime', input: 'datetime-local' },
        { field: 'birth_date', column: 'date', input: 'date' },
        { field: 'start_month', column: 'char', input: 'month' },
        { field: 'start_week', column: 'char', input: 'week' },
        { field: 'alarm', column: 'time', input: 'time' },
        { field: 'theme', column: 'char', input: 'color' },
        { field: 'photo', column: 'string', input: 'file', fileType: 'image', fileSize: 2048 },
        { field: 'document', column: 'string', input: 'file', fileType: 'mimes', mimes: 'pdf,docx', fileSize: 1024 },
        { field: 'quantity', column: 'integer', input: 'number' },
        { field: 'score', column: 'integer', input: 'range', minLength: 1, maxLength: 100, step: 5 },
        { field: 'price', column: 'decimal', input: 'number' },
        { field: 'rating', column: 'float', input: 'number' },
        { field: 'is_active', column: 'boolean', input: 'radio' },
        { field: 'status', column: 'enum', input: 'select', options: 'draft|published|archived' },
        { field: 'category', column: 'enum', input: 'radio', options: 'a|b|c' },
        { field: 'graduation_year', column: 'year', input: 'select' },
        { field: 'user_id', column: 'foreignId', input: 'select', constrain: 'User' },
        { field: 'approved', column: 'boolean', input: 'select' },
        { field: 'total_views', column: 'bigInteger', input: 'number' },
        { field: 'discount', column: 'double', input: 'number' },
    ]

    const wait = (ms) => new Promise((resolve) => setTimeout(resolve, ms))

    async function fillGeneratorTestMatrixRow(entry, index) {
        $('#btn-add').trigger('click')
        await wait(60)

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

    async function loadGeneratorTestMatrix() {
        const button = $('#btn-test-matrix')
        button.prop('disabled', true).text('Loading matrix...')

        // Start from a clean table: keep the template row, drop the rest.
        $('#tbl-field tbody tr:gt(0)').remove()

        for (const [index, entry] of GENERATOR_TEST_MATRIX.entries()) {
            // eslint-disable-next-line no-await-in-loop
            await fillGeneratorTestMatrixRow(entry, index)
        }

        generateNo()
        button.prop('disabled', false).text('Reload Test Matrix')
    }

    $(document).on('click', '#btn-test-matrix', function() {
        loadGeneratorTestMatrix()
    })
</script>
