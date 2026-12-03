<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use PHPUnit\Framework\Attributes\Test;

class MiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The full-version gate reads this cache; every test starts from
        // "full installed" so only the block-path tests touch it.
        file_put_contents(storage_path('generator.cache'), '{"simple_version_publish_count":0,"full_version_publish_count":2}');
    }

    protected function tearDown(): void
    {
        @unlink(storage_path('generator.cache'));

        parent::tearDown();
    }

    /**
     * The generator routes only respond in the local environment.
     */
    #[Test]
    public function the_generator_only_works_in_the_local_environment(): void
    {
        $this->get('/generators/create?for_test=1')->assertStatus(200)->assertSee('Generators');
    }

    /**
     * The full-version gate blocks the generators resource when no cache exists.
     */
    #[Test]
    public function the_full_version_gate_blocks_the_generators_store_route_without_cache(): void
    {
        @unlink(storage_path('generator.cache'));

        $this->postJson('/generators', $this->middlewarePayload('CacheAbsent'))
            ->assertForbidden();
    }

    /**
     * A simple-version cache still blocks the generators resource.
     */
    #[Test]
    public function the_full_version_gate_blocks_the_generators_store_route_with_the_simple_version(): void
    {
        file_put_contents(storage_path('generator.cache'), '{"simple_version_publish_count":1,"full_version_publish_count":0}');

        $this->postJson('/generators', $this->middlewarePayload('SimpleVersion'))
            ->assertForbidden();
    }

    /**
     * The full version lets the request past the middleware gate.
     */
    #[Test]
    public function the_full_version_gate_allows_the_generators_store_route_with_the_full_version(): void
    {
        file_put_contents(storage_path('generator.cache'), '{"simple_version_publish_count":0,"full_version_publish_count":1}');

        $this->postJson('/generators', $this->middlewarePayload('FullVersionGate'.random_int(100000, 999999)))
            ->assertCreated();
    }

    /**
     * The API guard lets non-API pages through without an API install.
     */
    #[Test]
    public function the_api_guard_allows_the_api_create_page_without_an_api_install(): void
    {
        $this->get('/api-generators/create')->assertStatus(200)->assertSee('API Generators');
    }

    /**
     * The API guard blocks API generation when the API was never installed.
     */
    #[Test]
    public function the_api_guard_blocks_the_api_store_route_without_an_api_install(): void
    {
        $this->postJson('/api-generators', ['generate_variant' => GeneratorVariant::API->value])
            ->assertForbidden()
            ->assertSee('install:api', false);
    }

    /**
     * Payload for the generators store route, minimal but valid per StoreGeneratorRequest rules.
     *
     * @return array<string, mixed>
     */
    private function middlewarePayload(string $modelName): array
    {
        return [
            'model' => $modelName,
            'generate_type' => GeneratorType::ONLY_MODEL_AND_MIGRATION->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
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
        ];
    }
}
