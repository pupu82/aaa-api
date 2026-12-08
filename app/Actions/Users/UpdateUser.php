<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;

class UpdateUser
{
    /**
     * Update the editable profile fields of an account. Only an admin may move
     * an account to another team or change its line; a user editing their own
     * profile changes the display name only.
     *
     * A line belongs to one plant, so moving an account to another team clears
     * its line unless the caller assigns a line in the same request.
     *
     * @param  array{name?: string, team_id?: int|null, line_id?: int|null}  $attributes
     */
    public function handle(User $actor, User $target, array $attributes): User
    {
        if (array_key_exists('name', $attributes)) {
            $target->name = $attributes['name'];
        }

        if ($actor->role === Role::Admin) {
            $teamChanged = false;

            if (array_key_exists('team_id', $attributes)) {
                $teamId = $attributes['team_id'] === null ? null : (int) $attributes['team_id'];
                $teamChanged = $target->team_id !== $teamId;
                $target->team_id = $teamId;
            }

            if (array_key_exists('line_id', $attributes)) {
                $target->line_id = $attributes['line_id'];
            } elseif ($teamChanged) {
                $target->line_id = null;
            }
        }

        $target->save();

        return $target;
    }
}
