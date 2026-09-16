<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceSubcategory;
use App\Models\Technician;
use Illuminate\Database\Seeder;

class MarketplaceCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            [
                'category' => ['name' => 'Plumbing', 'name_sw' => 'Mabomba', 'sort_order' => 10],
                'subcategories' => [
                    [
                        'name' => 'Domestic Plumbing',
                        'name_sw' => 'Mabomba ya Nyumbani',
                        'services' => [
                            ['name' => 'Pipe Leak Repair', 'name_sw' => 'Kurekebisha Bomba Linalovuja'],
                            ['name' => 'Tap and Sink Repair', 'name_sw' => 'Matengenezo ya Bomba na Sinki'],
                        ],
                    ],
                ],
            ],
            [
                'category' => ['name' => 'Electrical', 'name_sw' => 'Umeme', 'sort_order' => 20],
                'subcategories' => [
                    [
                        'name' => 'Domestic Electrical',
                        'name_sw' => 'Umeme wa Nyumbani',
                        'services' => [
                            ['name' => 'Socket Installation', 'name_sw' => 'Kufunga Soketi'],
                            ['name' => 'Wiring Repair', 'name_sw' => 'Matengenezo ya Nyaya'],
                        ],
                    ],
                ],
            ],
            [
                'category' => ['name' => 'Appliance Repair', 'name_sw' => 'Matengenezo ya Vifaa', 'sort_order' => 30],
                'subcategories' => [
                    [
                        'name' => 'Refrigeration',
                        'name_sw' => 'Friji',
                        'services' => [
                            ['name' => 'Fridge Repair', 'name_sw' => 'Matengenezo ya Friji'],
                            ['name' => 'AC Repair', 'name_sw' => 'Matengenezo ya AC'],
                        ],
                    ],
                ],
            ],
            [
                'category' => ['name' => 'Solar and Power', 'name_sw' => 'Sola na Umeme Mbadala', 'sort_order' => 40],
                'subcategories' => [
                    [
                        'name' => 'Solar Systems',
                        'name_sw' => 'Mifumo ya Sola',
                        'services' => [
                            ['name' => 'Solar Installation', 'name_sw' => 'Ufungaji wa Sola'],
                            ['name' => 'Inverter Repair', 'name_sw' => 'Matengenezo ya Inverter'],
                        ],
                    ],
                ],
            ],
            [
                'category' => ['name' => 'Computer Repair', 'name_sw' => 'Matengenezo ya Kompyuta', 'sort_order' => 50],
                'subcategories' => [
                    [
                        'name' => 'Computers and Printers',
                        'name_sw' => 'Kompyuta na Printa',
                        'services' => [
                            ['name' => 'Computer Repair', 'name_sw' => 'Matengenezo ya Kompyuta'],
                            ['name' => 'Printer Repair', 'name_sw' => 'Matengenezo ya Printa'],
                        ],
                    ],
                ],
            ],
        ];

        foreach ($catalog as $categoryRow) {
            $category = ServiceCategory::updateOrCreate(
                ['name' => $categoryRow['category']['name']],
                [
                    'name_sw' => $categoryRow['category']['name_sw'],
                    'status' => 'active',
                    'sort_order' => $categoryRow['category']['sort_order'],
                ],
            );

            foreach ($categoryRow['subcategories'] as $subcategoryRow) {
                $subcategory = ServiceSubcategory::updateOrCreate(
                    [
                        'service_category_id' => $category->id,
                        'name' => $subcategoryRow['name'],
                    ],
                    [
                        'name_sw' => $subcategoryRow['name_sw'],
                        'status' => 'active',
                        'sort_order' => 10,
                    ],
                );

                foreach ($subcategoryRow['services'] as $index => $serviceRow) {
                    Service::updateOrCreate(
                        ['name' => $serviceRow['name']],
                        [
                            'service_category_id' => $category->id,
                            'service_subcategory_id' => $subcategory->id,
                            'name_sw' => $serviceRow['name_sw'],
                            'pricing_mode' => 'QUOTE_REQUIRED',
                            'currency' => 'TZS',
                            'status' => 'active',
                            'sort_order' => ($index + 1) * 10,
                        ],
                    );
                }
            }
        }

        $this->attachExistingFundisToServices();
    }

    private function attachExistingFundisToServices(): void
    {
        $services = Service::query()->where('status', 'active')->get();

        Technician::query()->chunkById(100, function ($fundis) use ($services): void {
            foreach ($fundis as $fundi) {
                $profile = strtolower(implode(' ', array_filter([
                    $fundi->name,
                    $fundi->display_name,
                    is_array($fundi->skills) ? implode(' ', $fundi->skills) : $fundi->skills,
                    $fundi->bio,
                ])));

                $matches = $services->filter(function (Service $service) use ($profile): bool {
                    $name = strtolower($service->name);

                    return str_contains($profile, 'plumb') && str_contains($name, 'pipe')
                        || str_contains($profile, 'bomba') && str_contains($name, 'pipe')
                        || str_contains($profile, 'elect') && (str_contains($name, 'socket') || str_contains($name, 'wiring'))
                        || str_contains($profile, 'umeme') && (str_contains($name, 'socket') || str_contains($name, 'wiring'))
                        || str_contains($profile, 'appliance') && str_contains($name, 'repair')
                        || str_contains($profile, 'fridge') && str_contains($name, 'fridge')
                        || str_contains($profile, 'ac') && str_contains($name, 'ac')
                        || str_contains($profile, 'solar') && str_contains($name, 'solar')
                        || str_contains($profile, 'computer') && str_contains($name, 'computer')
                        || str_contains($profile, 'printer') && str_contains($name, 'printer');
                });

                if ($matches->isEmpty()) {
                    continue;
                }

                $fundi->services()->syncWithoutDetaching(
                    $matches->mapWithKeys(fn (Service $service) => [
                        $service->id => ['status' => 'active', 'is_primary' => false],
                    ])->all(),
                );
            }
        });
    }
}
