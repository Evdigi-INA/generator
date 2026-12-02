<?php

namespace Tests;

use EvdigiIna\Generator\Generators\Services\GeneratorService;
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

            $service = new GeneratorService;
            $snapshot = $this->invoke($service, 'snapshotPermissionNames');

            $createdId = $this->insertPermission('comment view');
            $this->insertRolePermission($createdId);

            $this->invoke($service, 'deletePermissionsCreatedSince', $snapshot);

            $this->assertSame(['post view'], $snapshot);
            $this->assertDatabaseHas('permissions', ['id' => $keepId]);
            $this->assertDatabaseMissing('permissions', ['id' => $createdId]);
            $this->assertSame(0, \DB::table('role_has_permissions')->count());
        } finally {
            Schema::dropIfExists('role_has_permissions');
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

    private function invoke(GeneratorService $service, string $method, mixed ...$arguments): mixed
    {
        $reflection = new \ReflectionMethod($service, $method);
        $reflection->setAccessible(true);

        return $reflection->invoke($service, ...$arguments);
    }
}
