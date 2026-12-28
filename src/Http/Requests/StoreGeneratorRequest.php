<?php

namespace EvdigiIna\Generator\Http\Requests;

use Closure;
use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;

class StoreGeneratorRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Every field row carries one entry in each of these arrays; a short array
     * would reach an unguarded index in the generators and fail with a 500
     * after some files were already written.
     *
     * @var array<int, string>
     */
    protected array $parallelArrays = [
        'column_types', 'input_types', 'requireds', 'uniques', 'select_options',
        'constrains', 'foreign_ids', 'on_update_foreign', 'on_delete_foreign',
        'min_lengths', 'max_lengths', 'steps', 'default_values', 'mimes',
        'files_sizes', 'file_types', 'indexes',
    ];

    protected function prepareForValidation(): void
    {
        $fieldCount = count((array) $this->input('fields'));

        // Older/cached API form JS omitted indexes[] for foreignId rows, leaving
        // the indexes array short and failing the parallel-array check below.
        // Pad it with nulls so cached pages keep working like the CLI does.
        if ($fieldCount > 0 && $this->has('indexes') && count((array) $this->input('indexes')) < $fieldCount) {
            $this->merge([
                'indexes' => array_pad((array) $this->input('indexes'), $fieldCount, null),
            ]);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $fieldCount = count((array) $this->input('fields'));

            foreach ($this->parallelArrays as $key) {
                if (! $this->has($key)) {
                    continue;
                }

                if (count((array) $this->input($key)) !== $fieldCount) {
                    $validator->errors()->add($key, "The {$key} must have the same number of entries as the fields.");
                }
            }
        });
    }

    /**
     * set the validation messages
     */
    public function messages(): array
    {
        return [
            'model.regex' => 'The model name may only contain letters, numbers, underscores, and slashes.',
            'generate_type.required' => 'The generate type field is required.',
            'input_types.*.required' => 'The input types field is required.',
            'fields.*.regex' => 'The field name may only contain letters and underscores.',
            'fields.*.distinct' => 'Each field name must be unique.',
            'fields.*.not_in' => 'The "id" column is generated automatically and cannot be used as a field name.',
            'requireds.*.required' => 'The requireds field is required.',
            'column_types.*.required' => 'The column types field is required.',
            'generate_variant.required' => 'The generate variant field is required.',
            'target.in' => 'The target must be generate; this version only ships generate stubs.',
            'menu.required_unless' => 'The menu field is required when header is not new.',
            'header.required' => 'The header field is required.',
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // `menu` is either the JSON payload of an existing menu or the literal
        // "new" when the menu is created inside an existing header, so the
        // JSON check only applies to the payload form.
        $menuValidations = [
            'menu' => [
                'required_unless:header,new',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value !== 'new' && json_decode((string) $value, associative: true) === null) {
                        $fail('The menu field must be a valid JSON string.');
                    }
                },
            ],
            'header' => ['required'],
        ];

        $validations = [
            // regex only for string, underscores("_") and slash("/")
            'model' => ['required', 'regex:/^[A-Za-z0-9_\/]+$/'],
            'generate_type' => ['required', new Enum(GeneratorType::class)],
            'input_types.*' => ['required'],
            'foreign_ids.*' => ['nullable'],
            'min_lengths.*' => ['nullable'],
            'max_lengths.*' => ['nullable'],
            'steps.*' => ['nullable'],
            'default_values.*' => ['nullable'],
            'fields' => ['required', 'array', 'min:1'],
            'fields.*' => ['required', 'regex:/^[A-Za-z_]+$/', 'not_in:id', 'distinct'],
            'requireds.*' => ['required', 'in:yes,no'],
            'mimes.*' => ['nullable', 'required_if:file_types.*,mimes'],
            'files_sizes.*' => ['nullable', 'required_if:input_types.*,file'],
            'select_options.*' => ['nullable', 'required_if:column_types.*,enum'],
            'constrains.*' => ['nullable', 'required_if:column_types.*,foreignId'],
            'file_types.*' => ['nullable', 'required_if:input_types.*,file', 'in:image,mimes'],
            'column_types.*' => ['required', 'in:'.implode(',', (new GeneratorService)->columnTypes())],
            'on_update_foreign.*' => ['nullable'],
            'on_delete_foreign.*' => ['nullable'],
            'new_header' => ['nullable'],
            'new_icon' => ['nullable'],
            'new_menu' => ['nullable'],
            'generate_seeder' => ['nullable'],
            'generate_factory' => ['nullable'],
            'soft_delete' => ['nullable', 'in:1,0,true,false'],
            'generate_tests' => ['nullable', 'in:1,0,on'],
            'uniques.*' => ['nullable', 'in:1,0,on'],
            // 'new_route' => ['required_if:header,new'],
            'new_submenu' => ['nullable'],
            'generate_variant' => ['required', new Enum(GeneratorVariant::class)],
            'generate_export' => ['nullable'],
            'generate_import' => ['nullable'],
            'with_auth' => ['nullable', 'in:0,1,on,true,false'],
            'generate_enum' => ['nullable', 'in:on,off'],
            'index_type' => ['nullable', 'in:datatables,pagination'],
            'indexes.*' => ['nullable', 'in:index,fulltext'],
            'export_extension' => ['nullable', 'in:csv,xls,xlsx'],
            'target' => ['nullable', 'in:generate'],
        ];

        if (GeneratorUtils::isGenerateApi() || request()->input('generate_type') == GeneratorType::ONLY_MODEL_AND_MIGRATION->value) {
            return $validations;
        }

        return [...$validations, ...$menuValidations];
    }
}
