<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorTestHelpers;

class GeneratorPageAndValidationTest extends TestCase
{
    use GeneratorTestHelpers;

    #[Test]
    public function it_can_render_generator_create_page(): void
    {
        $this->withoutExceptionHandling();
        $this->get('/generators/create?for_test=1')->assertStatus(200)->assertSee('Generators');
    }

    #[Test]
    public function it_can_render_simple_generator_create_page(): void
    {
        $this->get('/simple-generators/create')->assertStatus(200);
    }

    #[Test]
    public function it_can_render_api_generator_create_page(): void
    {
        $this->get('/api-generators/create')->assertStatus(200)->assertSee('API Generators');
    }

    #[Test]
    public function it_marks_the_unique_checkboxes_for_the_submit_handler(): void
    {
        $this->get('/simple-generators/create')->assertStatus(200)->assertSee('switch-uniques');

        $this->get('/generators/create?for_test=1')->assertStatus(200)->assertSee('switch-uniques');
    }

    #[Test]
    public function it_does_not_render_the_protect_routes_with_auth_checkbox(): void
    {
        foreach (['/generators/create?for_test=1', '/simple-generators/create', '/api-generators/create'] as $url) {
            $this->get($url)
                ->assertOk()
                ->assertDontSee('with_auth', false)
                ->assertDontSee('Protect Routes with Auth', false);
        }
    }

    #[Test]
    public function it_accepts_a_zero_for_an_unchecked_unique(): void
    {
        $modelName = 'UncheckedUnique'.$this->generateRandomString();
        $payload = $this->generatorPayload($modelName);
        $payload['uniques'] = ['0'];

        $this->postJson('/simple-generators', $payload)->assertSuccessful();
    }

    #[Test]
    public function it_validates_required_fields_on_store(): void
    {
        $this->postJson('/simple-generators', [])
            ->assertStatus(422);
    }

    #[Test]
    public function it_rejects_parallel_arrays_that_are_shorter_than_the_fields(): void
    {
        $payload = $this->generatorPayload('ShortArray'.$this->generateRandomString());
        $payload['fields'] = ['name', 'slug'];
        $payload['input_types'] = ['text', 'text'];
        $payload['requireds'] = ['yes', 'yes'];
        $payload['column_types'] = ['string'];

        $this->postJson('/simple-generators', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('column_types');
    }

    #[Test]
    public function it_rejects_an_unknown_generate_variant(): void
    {
        $payload = $this->generatorPayload('UnknownVariant'.$this->generateRandomString());
        $payload['generate_variant'] = 'Default';

        $this->postJson('/simple-generators', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('generate_variant');
    }

    #[Test]
    public function it_accepts_target_field(): void
    {
        $modelName = 'TargetTest'.$this->generateRandomString();

        $response = $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'target' => 'generate',
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
            'select_options' => [null],
            'constrains' => [null],
            'foreign_ids' => [null],
            'on_update_foreign' => [null],
            'on_delete_foreign' => [null],
            'min_lengths' => [null],
            'max_lengths' => [null],
            'mimes' => [null],
            'files_sizes' => [null],
            'file_types' => [null],
            'steps' => [null],
            'default_values' => [null],
        ]);

        $response->assertCreated();
    }

    #[Test]
    public function it_rejects_a_target_that_has_no_stubs(): void
    {
        $payload = $this->generatorPayload('TargetLivewire'.$this->generateRandomString());
        $payload['target'] = 'livewire';

        $this->postJson('/generators', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('target');
    }
}
