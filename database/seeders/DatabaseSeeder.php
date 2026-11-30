<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // NUEVO: primero creamos roles y permisos.
        // Debe ir ANTES de crear usuarios porque luego asignamos rol al admin.
        // Si los roles no existen al hacer syncRoles(), Spatie lanzaría un error.
        $this->call(RolesAndPermissionsSeeder::class);

        // La contraseña del admin sale de ADMIN_PASSWORD. En producción es obligatoria:
        // nunca se crea un super-admin con la contraseña pública 'password'.
        $password = config('app.admin_password');

        if (blank($password)) {
            if (app()->isProduction()) {
                throw new \RuntimeException('Definí ADMIN_PASSWORD en el .env antes de correr el seeder en producción.');
            }

            $password = 'password';
        }

        // firstOrCreate: si el admin ya existe NO se toca su contraseña al re-seedear.
        $admin = User::firstOrCreate(
            ['email' => config('app.admin_email')],
            [
                'name' => 'Administrador',
                'password' => $password,
                'email_verified_at' => now(),
            ],
        );

        // NUEVO: asignamos el rol 'super-admin' al usuario administrador.
        // syncRoles() reemplaza TODOS los roles actuales por exactamente los que se pasan.
        // Diferencia con assignRole(): assignRole() agrega, syncRoles() reemplaza.
        // Usamos syncRoles() para garantizar que al re-seedear no acumule roles duplicados.
        $admin->syncRoles('super-admin');
    }
}
