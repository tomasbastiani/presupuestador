<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\User;
use App\Services\CompanyRegistrar;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Empresas, usuarios y clientes de demo. Credenciales SOLO para uso local.
 */
class DemoCompaniesSeeder extends Seeder
{
    public function run(CompanyRegistrar $registrar): void
    {
        $owner = $registrar->register([
            'name' => 'Reformas del Sur',
            'cuit' => '30-71234567-8',
            'address' => 'Av. Belgrano 1234, CABA',
            'phone' => '11 4567-8900',
            'email' => 'contacto@reformasdelsur.test',
            'primary_color' => '#B45309',
            'default_margin_pct' => 30,
            'iva_pct' => 21,
            'quote_validity_days' => 7,
        ], ['name' => 'Laura Gómez', 'email' => 'owner@demo.test', 'password' => 'password']);

        User::create([
            'company_id' => $owner->company_id, 'name' => 'Martín Presupuestista', 'email' => 'presupuestista@demo.test',
            'password' => Hash::make('password'), 'role' => User::ROLE_ESTIMATOR, 'is_active' => true,
        ]);

        foreach ([
            ['name' => 'Consorcio Av. Rivadavia 4500', 'email' => 'admin@rivadavia4500.test', 'phone' => '11 5555-1001', 'address' => 'Av. Rivadavia 4500, CABA'],
            ['name' => 'Carolina Pérez', 'email' => 'carolina.perez@mail.test', 'phone' => '11 5555-1002', 'address' => 'Gorriti 3300, CABA'],
            ['name' => 'Estudio Contable Ramos', 'email' => 'oficina@ramos.test', 'phone' => '11 5555-1003', 'address' => 'Tucumán 800, CABA', 'cuit' => '30-70000000-1'],
            ['name' => 'Diego Fernández', 'email' => 'diego.f@mail.test', 'phone' => '11 5555-1004', 'address' => 'Av. San Martín 2100, Vicente López'],
        ] as $c) {
            Customer::create(array_merge($c, ['company_id' => $owner->company_id]));
        }

        $other = $registrar->register([
            'name' => 'Pinturas Ejemplo',
            'primary_color' => '#1D4ED8',
            'default_margin_pct' => 25,
            'quote_validity_days' => 10,
        ], ['name' => 'Pedro Ejemplo', 'email' => 'owner@pinturas.test', 'password' => 'password']);

        Customer::create(['company_id' => $other->company_id, 'name' => 'Cliente de Pinturas Ejemplo', 'email' => 'cliente@pinturas.test']);
    }
}
