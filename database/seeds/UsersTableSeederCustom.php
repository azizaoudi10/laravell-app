<?php

use Illuminate\Database\Seeder;
use TCG\Voyager\Models\Role;
use TCG\Voyager\Models\User;

class UsersTableSeederCustom extends Seeder
{
    /**
     * Auto generated seed file.
     *
     * @return void
     */
    public function run()
    {
        if (! config('voyager.adminPassword')) {
            throw new RuntimeException('Définir ADMIN_PASSWORD dans .env avant l\'installation.');
        }

        $role = Role::where('name', 'adminweb')->firstOrFail();

        User::create([
            'name'           => 'Admin Web',
            'email'          => 'adminweb@adminweb.com',
            'password'       => bcrypt(config('voyager.adminPassword')),
            'remember_token' => str_random(60),
            'role_id'        => $role->id,
        ]);
    }
}
