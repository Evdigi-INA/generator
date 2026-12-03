<?php

namespace EvdigiIna\Generator\Http\Requests;

/**
 * Field rules shared with the full generator form. The simple form sends the
 * same field arrays minus the sidebar menu inputs, so it inherits everything
 * except the menu rules and messages.
 */
class StoreSimpleGeneratorRequest extends StoreGeneratorRequest
{
    /**
     * set the validation messages
     */
    public function messages(): array
    {
        return array_diff_key(parent::messages(), array_flip([
            'menu.required_unless',
            'header.required',
        ]));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();

        unset($rules['menu'], $rules['header'], $rules['new_header'], $rules['new_icon'], $rules['new_menu'], $rules['new_submenu']);

        return $rules;
    }
}
