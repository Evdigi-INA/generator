<?php

namespace Tests\Concerns;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use Random\RandomException;

trait GeneratorTestHelpers
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->afterApplicationCreated(function () {
            file_put_contents(storage_path('generator.cache'), '{"simple_version_publish_count":0,"full_version_publish_count":2}');
        });

        $this->beforeApplicationDestroyed(function () {
            file_put_contents(storage_path('generator.cache'), '{"simple_version_publish_count":0,"full_version_publish_count":2}');
        });
    }

    /**
     * @throws RandomException
     */
    public function generateRandomString(int $length = 5): string
    {
        $characters = 'abcdefghijklmnopqrstuvwxyz';
        $charactersLength = strlen($characters);
        $randomString = '';

        for ($i = 0; $i < $length - 1; $i++) {
            $randomString .= $characters[random_int(0, $charactersLength - 1)];
        }

        // End on a consonant so the generated model name is never read as a plural.
        $consonants = 'bcdfghjklmnpqrtvwxyz';

        return $randomString.$consonants[random_int(0, strlen($consonants) - 1)];
    }

    /**
     * @return array<string, mixed>
     */
    private function generatorPayload(string $modelName): array
    {
        return [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'header' => 'new',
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
