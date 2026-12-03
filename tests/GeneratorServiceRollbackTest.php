<?php

namespace Tests;

use EvdigiIna\Generator\Generators\PermissionGenerator;
use EvdigiIna\Generator\Generators\Services\RollbackManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class GeneratorServiceRollbackTest extends TestCase
{
    #[Test]
    public function it_deletes_only_the_permissions_created_by_a_failed_run(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
        });

        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        try {
            $keepId = $this->insertPermission('post view');

            $rollback = new RollbackManager;
            $snapshot = $rollback->snapshotPermissionNames();

            $createdId = $this->insertPermission('comment view');
            $this->insertRolePermission($createdId);

            $rollback->deletePermissionsCreatedSince($snapshot);

            $this->assertSame(['post view'], $snapshot);
            $this->assertDatabaseHas('permissions', ['id' => $keepId]);
            $this->assertDatabaseMissing('permissions', ['id' => $createdId]);
            $this->assertSame(0, \DB::table('role_has_permissions')->count());
        } finally {
            Schema::dropIfExists('role_has_permissions');
            Schema::dropIfExists('permissions');
        }
    }

    #[Test]
    public function it_detects_name_collisions_without_touching_the_database(): void
    {
        $wanted = ['collision view', 'collision create', 'collision edit', 'collision delete'];

        $this->assertSame(
            ['collision view', 'collision delete'],
            PermissionGenerator::collidingNames($wanted, ['collision view', 'other row', 'collision delete']),
        );
        $this->assertSame([], PermissionGenerator::collidingNames($wanted, ['other row']));
        $this->assertSame(
            ['collision view', 'collision delete'],
            (function (): array {
                $request = ['model' => 'Collision', 'generate_variant' => 'default'];
                $existing = ['collision view', 'collision delete'];

                return PermissionGenerator::collidingNames(PermissionGenerator::expectedPermissionNames($request), $existing);
            })(),
        );
    }

    #[Test]
    public function generate_variant_changes_the_expected_permission_set(): void
    {
        $this->assertSame(
            ['widget view', 'widget create'],
            PermissionGenerator::expectedPermissionNames(['model' => 'Widget', 'generate_variant' => 'single-form']),
        );
        $this->assertCount(
            4,
            PermissionGenerator::expectedPermissionNames(['model' => 'Widget', 'generate_variant' => 'default']),
        );
    }

    #[Test]
    public function it_keeps_a_manual_permission_when_the_names_collide(): void
    {
        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
        });

        Schema::create('roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
        });

        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });

        try {
            // A manual row using a name the generator would also create.
            $manualId = $this->insertPermission('collision view');

            // Same owner, same name: only recorded IDs are deleted, so a
            // different-ID manual row always survives an ID-based delete.
            $rollback = new RollbackManager;
            $rollback->deletePermissionsByIds([]);
            $this->assertDatabaseHas('permissions', ['id' => $manualId]);

            $rollback->deletePermissionsByIds([$manualId + 999]);
            $this->assertDatabaseHas('permissions', ['id' => $manualId]);

            $rollback->deletePermissionsByIds([$manualId]);
            $this->assertDatabaseMissing('permissions', ['id' => $manualId]);
        } finally {
            Schema::dropIfExists('role_has_permissions');
            Schema::dropIfExists('roles');
            Schema::dropIfExists('permissions');
        }
    }

    private function insertPermission(string $name): int
    {
        return (int) \DB::table('permissions')->insertGetId([
            'name' => $name,
            'guard_name' => 'web',
        ]);
    }

    private function insertRolePermission(int $permissionId): void
    {
        \DB::table('role_has_permissions')->insert([
            'permission_id' => $permissionId,
            'role_id' => 1,
        ]);
    }
}
