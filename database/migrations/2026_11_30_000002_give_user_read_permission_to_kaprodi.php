<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $permission = Permission::firstOrCreate([
            'name' => 'user.read',
            'guard_name' => 'api',
        ]);

        $kaprodiRole = Role::where('name', UserRole::KAPRODI->value)
            ->where('guard_name', 'api')
            ->first();

        if ($kaprodiRole) {
            $kaprodiRole->givePermissionTo($permission);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $kaprodiRole = Role::where('name', UserRole::KAPRODI->value)
            ->where('guard_name', 'api')
            ->first();

        if ($kaprodiRole) {
            $kaprodiRole->revokePermissionTo('user.read');
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
};
