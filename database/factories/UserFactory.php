<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => 'password',
            'remember_token' => null,
        ];
    }

    /** Makes the user a member of the workspace being acted for (tests set one up first). */
    public function withRole(string $role): static
    {
        return $this->afterCreating(function (User $user) use ($role) {
            if ($workspace = app(CurrentWorkspace::class)->get()) {
                $workspace->addMember($user, $role);
                $user->forceFill(['current_workspace_id' => $workspace->id])->save();
            }
        });
    }

    public function owner(): static
    {
        return $this->withRole('owner');
    }

    public function admin(): static
    {
        return $this->withRole('admin');
    }

    public function manager(): static
    {
        return $this->withRole('manager');
    }

    public function agent(): static
    {
        return $this->withRole('member');
    }

    public function viewer(): static
    {
        return $this->withRole('viewer');
    }

    public function unverified(): static
    {
        return $this->state(['email_verified_at' => null]);
    }
}
