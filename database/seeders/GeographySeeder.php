<?php

namespace Database\Seeders;

use App\Models\DataSource;
use App\Models\Lga;
use App\Models\State;
use Illuminate\Database\Seeder;

class GeographySeeder extends Seeder
{
    public function run(): void
    {
        $sourceId = DataSource::query()->where('key', 'inec-states-and-fct')->value('id');

        $states = [
            ['Abia', 'AB', 'South East', 'Umuahia', 5.4527, 7.5248],
            ['Adamawa', 'AD', 'North East', 'Yola', 9.3265, 12.3984],
            ['Akwa Ibom', 'AK', 'South South', 'Uyo', 5.0378, 7.9128],
            ['Anambra', 'AN', 'South East', 'Awka', 6.2109, 6.9370],
            ['Bauchi', 'BA', 'North East', 'Bauchi', 10.3103, 9.8439],
            ['Bayelsa', 'BY', 'South South', 'Yenagoa', 4.7719, 6.0699],
            ['Benue', 'BE', 'North Central', 'Makurdi', 7.3369, 8.7404],
            ['Borno', 'BO', 'North East', 'Maiduguri', 11.8846, 13.1510],
            ['Cross River', 'CR', 'South South', 'Calabar', 5.8702, 8.5988],
            ['Delta', 'DE', 'South South', 'Asaba', 5.5325, 5.8987],
            ['Ebonyi', 'EB', 'South East', 'Abakaliki', 6.2649, 8.0139],
            ['Edo', 'ED', 'South South', 'Benin City', 6.3350, 5.6037],
            ['Ekiti', 'EK', 'South West', 'Ado Ekiti', 7.7199, 5.3112],
            ['Enugu', 'EN', 'South East', 'Enugu', 6.4584, 7.5464],
            ['Federal Capital Territory', 'FC', 'North Central', 'Abuja', 9.0765, 7.3986],
            ['Gombe', 'GO', 'North East', 'Gombe', 10.3639, 11.1920],
            ['Imo', 'IM', 'South East', 'Owerri', 5.5720, 7.0588],
            ['Jigawa', 'JI', 'North West', 'Dutse', 12.2280, 9.5616],
            ['Kaduna', 'KD', 'North West', 'Kaduna', 10.5105, 7.4165],
            ['Kano', 'KN', 'North West', 'Kano', 12.0022, 8.5920],
            ['Katsina', 'KT', 'North West', 'Katsina', 12.9908, 7.6018],
            ['Kebbi', 'KE', 'North West', 'Birnin Kebbi', 12.4539, 4.1975],
            ['Kogi', 'KO', 'North Central', 'Lokoja', 7.7337, 6.6906],
            ['Kwara', 'KW', 'North Central', 'Ilorin', 8.9669, 4.3874],
            ['Lagos', 'LA', 'South West', 'Ikeja', 6.5244, 3.3792],
            ['Nasarawa', 'NA', 'North Central', 'Lafia', 8.4906, 8.5200],
            ['Niger', 'NI', 'North Central', 'Minna', 9.6139, 6.5569],
            ['Ogun', 'OG', 'South West', 'Abeokuta', 7.1600, 3.3480],
            ['Ondo', 'ON', 'South West', 'Akure', 7.2500, 5.1950],
            ['Osun', 'OS', 'South West', 'Osogbo', 7.5629, 4.5200],
            ['Oyo', 'OY', 'South West', 'Ibadan', 8.1574, 3.6147],
            ['Plateau', 'PL', 'North Central', 'Jos', 9.2182, 9.5179],
            ['Rivers', 'RI', 'South South', 'Port Harcourt', 4.8396, 6.9112],
            ['Sokoto', 'SO', 'North West', 'Sokoto', 13.0059, 5.2476],
            ['Taraba', 'TA', 'North East', 'Jalingo', 8.0000, 10.5000],
            ['Yobe', 'YO', 'North East', 'Damaturu', 12.0000, 11.5000],
            ['Zamfara', 'ZA', 'North West', 'Gusau', 12.1700, 6.6600],
        ];

        foreach ($states as [$name, $code, $zone, $capital, $latitude, $longitude]) {
            State::query()->updateOrCreate(
                ['code' => $code],
                compact('name', 'code', 'capital', 'latitude', 'longitude') + [
                    'geopolitical_zone' => $zone,
                    'data_source_id' => $sourceId,
                    'source_record_id' => 'state:'.$code,
                ],
            );
        }

        $lgas = [
            'OS' => [
                'Aiyedaade', 'Aiyedire', 'Atakumosa East', 'Atakumosa West', 'Boluwaduro',
                'Boripe', 'Ede North', 'Ede South', 'Egbedore', 'Ejigbo', 'Ife Central',
                'Ife East', 'Ife North', 'Ife South', 'Ifedayo', 'Ifelodun', 'Ila',
                'Ilesa East', 'Ilesa West', 'Irepodun', 'Irewole', 'Isokan', 'Iwo',
                'Obokun', 'Odo Otin', 'Ola Oluwa', 'Olorunda', 'Oriade', 'Orolu', 'Osogbo',
            ],
            'EK' => [
                'Ado Ekiti', 'Efon', 'Ekiti East', 'Ekiti South-West', 'Ekiti West',
                'Emure', 'Gbonyin', 'Ido-Osi', 'Ijero', 'Ikere', 'Ikole', 'Ilejemeje',
                'Irepodun/Ifelodun', 'Ise/Orun', 'Moba', 'Oye',
            ],
        ];

        foreach ($lgas as $stateCode => $names) {
            $state = State::query()->where('code', $stateCode)->firstOrFail();

            foreach ($names as $index => $name) {
                Lga::query()->updateOrCreate(
                    ['state_id' => $state->id, 'name' => $name],
                    [
                        'code' => sprintf('NG-%s-%02d', $stateCode, $index + 1),
                        'data_source_id' => $sourceId,
                        'source_record_id' => sprintf('lga:%s:%02d', $stateCode, $index + 1),
                    ],
                );
            }
        }
    }
}
