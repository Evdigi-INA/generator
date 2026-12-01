<?php

namespace EvdigiIna\Generator\Generators;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionGenerator
{
    /**
     * Generate new permissions to config.permissions.permissions(used for permissions seeder).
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
                subject: json_encode(value: [
                    'group' => $modelNamePlural,
                    'access' => [
                        "$modelNameSingular view",
                        "$modelNameSingular create",
                        "$modelNameSingular edit",
                        "$modelNameSingular delete",
                    ],
                ])
            );

            $path = config_path('permission.php');

            if (! file_exists($path)) {
                return;
            }

            $content = file_get_contents(filename: $path);

            if (str_contains($content, "'group' => '$modelNamePlural'")) {
                $this->insertRoleAndPermissions(model: $modelNameSingular);

                return;
            }

            $closingPattern = "\n    ],\n];";
            $pos = strrpos(haystack: $content, needle: $closingPattern);

            if ($pos === false) {
                return;
            }

            $replacement = ",\n        ".$stringPermissions."\n    ],\n];";
            $newPermissionFile = substr_replace(string: $content, replace: $replacement, offset: $pos, length: strlen(string: $closingPattern));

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
