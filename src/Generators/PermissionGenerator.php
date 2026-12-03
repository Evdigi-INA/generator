<?php

namespace EvdigiIna\Generator\Generators;

use EvdigiIna\Generator\Enums\GeneratorVariant;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionGenerator
{
    /**
     * A single form module only registers index and store, so it gets two permissions
     * instead of four that point at routes that do not exist.
     *
     * @return array<int, string>
     */
    private function actions(string $modelNameSingular): array
    {
        $actions = ['view', 'create', 'edit', 'delete'];

        if (GeneratorUtils::checkGeneratorVariant() === GeneratorVariant::SINGLE_FORM->value) {
            $actions = ['view', 'create'];
        }

        return array_map(fn (string $action): string => "$modelNameSingular $action", $actions);
    }

    /**
     * The exact permission names a generate run creates for this request.
     * Mirrors generate(): nothing when is_simple_generator (CLI), otherwise
     * the four "<singular> <action>" rows insertRoleAndPermissions writes.
     *
     * @param  array<string, mixed>  $request
     * @return array<int, string>
     */
    public static function expectedPermissionNames(array $request): array
    {
        if (! empty($request['is_simple_generator'])) {
            return [];
        }

        $model = (string) ($request['model'] ?? '');

        if ($model === '') {
            return [];
        }

        $singular = GeneratorUtils::cleanSingularLowerCase(GeneratorUtils::setModelName($model, 'default'));

        return array_map(fn (string $action): string => "{$singular} {$action}", ['view', 'create', 'edit', 'delete']);
    }

    /**     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        if (empty($request['is_simple_generator'])) {
            $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
            $modelNamePlural = GeneratorUtils::cleanPluralLowerCase(string: $model);
            $modelNameSingular = GeneratorUtils::cleanSingularLowerCase(string: $model);

            $stringPermissions = str_replace(
                search: ['{', '}', ':', '"', ','],
                replace: ['[', ']', ' => ', "'", ', '],
                subject: (string) json_encode(value: [
                    'group' => $modelNamePlural,
                    'access' => $this->actions($modelNameSingular),
                ])
            );

            $path = config_path('permission.php');

            if (! file_exists($path)) {
                return;
            }

            $content = file_get_contents(filename: $path);

            if ($content === false) {
                throw new RuntimeException(message: "Unable to read {$path}.");
            }

            if (str_contains($content, "'group' => '$modelNamePlural'")) {
                $this->insertRoleAndPermissions(model: $modelNameSingular);

                return;
            }

            $closingPattern = "\n    ],\n];";
            $eol = str_contains($content, "\r\n") ? "\r\n" : "\n";
            $normalized = str_replace(search: "\r\n", replace: "\n", subject: $content);
            $pos = strrpos(haystack: $normalized, needle: $closingPattern);

            if ($pos === false) {
                return;
            }

            // Keep the array valid whatever the last entry looks like: with a trailing
            // comma (the published format) no extra separator is needed, without one it is.
            $separator = str_ends_with(rtrim(substr($normalized, 0, $pos)), ',') ? '' : ',';

            $replacement = $separator."\n        ".$stringPermissions."\n    ],\n];";
            $newPermissionFile = substr_replace(string: $normalized, replace: $replacement, offset: $pos, length: strlen(string: $closingPattern));
            $newPermissionFile = str_replace(search: "\n", replace: $eol, subject: $newPermissionFile);

            file_put_contents(filename: $path, data: $newPermissionFile);

            $this->insertRoleAndPermissions(model: $modelNameSingular);
        }
    }

    /**
     * Insert new role & permissions then give an admin that permissions.
     */
    protected function insertRoleAndPermissions(string $model): void
    {
        if (! class_exists(Permission::class) || ! class_exists(Role::class)) {
            return;
        }

        $role = Role::where('name', 'admin')->first();

        if (! $role) {
            return;
        }

        $permissions = [
            ['name' => "$model view", 'guard_name' => 'web'],
            ['name' => "$model create", 'guard_name' => 'web'],
            ['name' => "$model edit", 'guard_name' => 'web'],
            ['name' => "$model delete", 'guard_name' => 'web'],
        ];

        foreach ($permissions as $p) {
            $permission = Permission::firstOrCreate($p);

            $role->givePermissionTo(permissions: $permission);
        }
    }
}
