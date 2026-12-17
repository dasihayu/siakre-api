<?php

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RoleAndPermissionSeeder::class);
});

test('administrator can list all users by default with standard response format', function () {
    /** @var User $admin */
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    $admin->assignRole(UserRole::ADMINISTRATOR->value);
    $token = auth('api')->login($admin);

    User::factory()->count(12)->create();

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/users');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'code',
            'message',
            'data' => [
                '*' => ['id', 'nama', 'email', 'role', 'created_at', 'updated_at'],
            ],
        ])
        ->assertJsonCount(13, 'data')
        ->assertJsonMissingPath('pagination')
        ->assertJson([
            'success' => true,
            'code' => 200,
        ]);
});

test('administrator can paginate users using length query parameter', function () {
    /** @var User $admin */
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    $admin->assignRole(UserRole::ADMINISTRATOR->value);
    $token = auth('api')->login($admin);

    User::factory()->count(12)->create();

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/users?length=10');

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'code',
            'message',
            'data' => [
                '*' => ['id', 'nama', 'email', 'role', 'created_at', 'updated_at'],
            ],
            'pagination' => [
                'total',
                'per_page',
                'current_page',
                'last_page',
                'next_page_url',
                'prev_page_url',
            ],
        ])
        ->assertJsonCount(10, 'data')
        ->assertJson([
            'success' => true,
            'code' => 200,
            'pagination' => [
                'total' => 13,
                'per_page' => 10,
                'current_page' => 1,
                'last_page' => 2,
            ],
        ]);
});

test('administrator can filter users by role and combine with length pagination', function () {
    /** @var User $admin */
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    $admin->assignRole(UserRole::ADMINISTRATOR->value);
    $token = auth('api')->login($admin);

    User::factory()->count(3)->create(['role' => UserRole::DOSEN]);
    User::factory()->count(2)->create(['role' => UserRole::KAPRODI]);

    $allDosenResponse = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/users?role=DOSEN');

    $allDosenResponse->assertStatus(200)
        ->assertJsonCount(3, 'data')
        ->assertJsonMissingPath('pagination');

    foreach ($allDosenResponse->json('data') as $user) {
        expect($user['role'])->toBe(UserRole::DOSEN->value);
    }

    $lowercaseResponse = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/users?role=dosen&length=2');

    $lowercaseResponse->assertStatus(200)
        ->assertJsonCount(2, 'data')
        ->assertJson([
            'pagination' => [
                'total' => 3,
                'per_page' => 2,
                'last_page' => 2,
            ],
        ]);
});

test('administrator can create a new user with polines email', function () {
    /** @var User $admin */
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    $admin->assignRole(UserRole::ADMINISTRATOR->value);
    $token = auth('api')->login($admin);

    $userData = [
        'nama' => 'Dr. Andi Wijaya',
        'email' => 'andi@polines.ac.id',
        'password' => 'password123',
        'role' => UserRole::KAPRODI->value,
    ];

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/users', $userData);

    $response->assertStatus(201)
        ->assertJson([
            'success' => true,
            'code' => 201,
            'data' => [
                'nama' => 'Dr. Andi Wijaya',
                'email' => 'andi@polines.ac.id',
                'role' => 'KAPRODI',
            ],
        ]);

    $this->assertDatabaseHas('users', ['email' => 'andi@polines.ac.id']);
});

test('creating user with non-polines email is rejected with 422', function () {
    /** @var User $admin */
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    $admin->assignRole(UserRole::ADMINISTRATOR->value);
    $token = auth('api')->login($admin);

    $userData = [
        'nama' => 'Dr. Andi Wijaya',
        'email' => 'andi@gmail.com',
        'password' => 'password123',
        'role' => UserRole::KAPRODI->value,
    ];

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/users', $userData);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

test('updating user with non-polines email is rejected with 422', function () {
    /** @var User $admin */
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    $admin->assignRole(UserRole::ADMINISTRATOR->value);
    $token = auth('api')->login($admin);

    $targetUser = User::factory()->create(['role' => UserRole::DOSEN]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/users/{$targetUser->id}", [
            'email' => 'invalid@yahoo.com',
        ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['email']);
});

test('administrator can view user detail', function () {
    /** @var User $admin */
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    $admin->assignRole(UserRole::ADMINISTRATOR->value);
    $token = auth('api')->login($admin);

    $targetUser = User::factory()->create(['name' => 'Siti Aminah']);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/users/{$targetUser->id}");

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'code' => 200,
            'data' => [
                'id' => $targetUser->id,
                'nama' => 'Siti Aminah',
            ],
        ]);
});

test('administrator can update a user', function () {
    /** @var User $admin */
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    $admin->assignRole(UserRole::ADMINISTRATOR->value);
    $token = auth('api')->login($admin);

    $targetUser = User::factory()->create(['role' => UserRole::DOSEN]);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/users/{$targetUser->id}", [
            'nama' => 'Dr. Siti Aminah, M.Kom',
            'role' => UserRole::KAPRODI->value,
        ]);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'code' => 200,
            'data' => [
                'id' => $targetUser->id,
                'nama' => 'Dr. Siti Aminah, M.Kom',
                'role' => 'KAPRODI',
            ],
        ]);
});

test('administrator can delete a user', function () {
    /** @var User $admin */
    $admin = User::factory()->create(['role' => UserRole::ADMINISTRATOR]);
    $admin->assignRole(UserRole::ADMINISTRATOR->value);
    $token = auth('api')->login($admin);

    $targetUser = User::factory()->create();

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/users/{$targetUser->id}");

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'code' => 200,
            'data' => null,
        ]);

    $this->assertDatabaseMissing('users', ['id' => $targetUser->id]);
});

test('kaprodi role can get users list and detail', function () {
    /** @var User $kaprodi */
    $kaprodi = User::factory()->create(['role' => UserRole::KAPRODI]);
    $kaprodi->assignRole(UserRole::KAPRODI->value);
    $token = auth('api')->login($kaprodi);

    $targetUser = User::factory()->create(['name' => 'Target User', 'role' => UserRole::DOSEN]);

    $listResponse = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/users');

    $listResponse->assertStatus(200)
        ->assertJson([
            'success' => true,
            'code' => 200,
        ]);

    $detailResponse = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson("/api/users/{$targetUser->id}");

    $detailResponse->assertStatus(200)
        ->assertJson([
            'success' => true,
            'code' => 200,
            'data' => [
                'id' => $targetUser->id,
                'nama' => 'Target User',
            ],
        ]);
});

test('kaprodi role cannot create, update, or delete users', function () {
    /** @var User $kaprodi */
    $kaprodi = User::factory()->create(['role' => UserRole::KAPRODI]);
    $kaprodi->assignRole(UserRole::KAPRODI->value);
    $token = auth('api')->login($kaprodi);

    $targetUser = User::factory()->create(['role' => UserRole::DOSEN]);

    // Create attempt
    $createResponse = $this->withHeader('Authorization', "Bearer {$token}")
        ->postJson('/api/users', [
            'nama' => 'New User',
            'email' => 'newuser@polines.ac.id',
            'password' => 'password123',
            'role' => UserRole::DOSEN->value,
        ]);
    $createResponse->assertStatus(403);

    // Update attempt
    $updateResponse = $this->withHeader('Authorization', "Bearer {$token}")
        ->putJson("/api/users/{$targetUser->id}", [
            'nama' => 'Updated User',
        ]);
    $updateResponse->assertStatus(403);

    // Delete attempt
    $deleteResponse = $this->withHeader('Authorization', "Bearer {$token}")
        ->deleteJson("/api/users/{$targetUser->id}");
    $deleteResponse->assertStatus(403);
});

test('dosen role cannot access users list', function () {
    /** @var User $dosen */
    $dosen = User::factory()->create(['role' => UserRole::DOSEN]);
    $dosen->assignRole(UserRole::DOSEN->value);
    $token = auth('api')->login($dosen);

    $response = $this->withHeader('Authorization', "Bearer {$token}")
        ->getJson('/api/users');

    $response->assertStatus(403)
        ->assertJson([
            'success' => false,
            'code' => 403,
            'data' => null,
        ]);
});

test('unauthenticated request is rejected with 401', function () {
    $response = $this->getJson('/api/users');

    $response->assertStatus(401)
        ->assertJson([
            'success' => false,
            'code' => 401,
            'data' => null,
        ]);
});

test('unauthenticated request without accept json header returns 401 json response', function () {
    $response = $this->get('/api/users');

    $response->assertStatus(401)
        ->assertJson([
            'success' => false,
            'code' => 401,
            'message' => 'Unauthenticated.',
        ]);
});
