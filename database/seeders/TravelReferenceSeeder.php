<?php

namespace Database\Seeders;

use App\Models\Airport;
use App\Models\VisaRule;
use App\Support\WorldGeo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class TravelReferenceSeeder extends Seeder
{
    /** Date the open Passport Index dataset snapshot was imported into database/data. */
    private const WORLD_DATASET_DATE = '2026-12-04';

    public function run(): void
    {
        $this->seedWorldAirports();
        $this->seedWorldVisaRules();
        $this->seedCuratedReference();
    }

    /**
     * Every commercial airport (large/medium with scheduled service) from OurAirports.
     */
    private function seedWorldAirports(): void
    {
        $now = now();
        $rows = [];
        foreach (WorldGeo::airports() as $a) {
            $country = WorldGeo::country($a['country_code']);
            if ($country === null) {
                continue;
            }
            $rows[] = [
                'iata' => $a['iata'],
                'city' => mb_substr($a['city'], 0, 120),
                'country_code' => $a['country_code'],
                'country_name' => $country['name'],
                'name' => mb_substr($a['name'], 0, 190),
                'lat' => (float) $a['lat'],
                'lon' => (float) $a['lon'],
                'airport_type' => $a['type'],
                'is_popular_origin' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($rows): void {
            foreach (array_chunk($rows, 400) as $chunk) {
                Airport::query()->upsert(
                    $chunk,
                    ['iata'],
                    ['city', 'country_code', 'country_name', 'name', 'lat', 'lon', 'airport_type', 'updated_at']
                );
            }
        });
    }

    /**
     * Visa requirements for all destination countries from the open Passport Index dataset.
     * Curated rules in seedCuratedReference() overwrite these where we have verified official sources.
     */
    private function seedWorldVisaRules(): void
    {
        $path = database_path('data/passport_rules.csv');
        if (! is_file($path) || ($fh = fopen($path, 'r')) === false) {
            return;
        }

        $now = now();
        $rows = [];
        fgetcsv($fh, escape: '\\');
        while (($row = fgetcsv($fh, escape: '\\')) !== false) {
            if (count($row) < 3) {
                continue;
            }
            [$passport, $destination, $requirement] = array_map('trim', $row);
            if ($passport === $destination || $requirement === '-1') {
                continue;
            }
            $iata = WorldGeo::primaryIata($destination);
            $country = WorldGeo::country($destination);
            if ($iata === null || $country === null) {
                continue;
            }

            [$status, $maxStay, $notes] = $this->mapRequirement($requirement, $country['name']);

            $rows[] = [
                'passport_country' => $passport,
                'destination_country' => $destination,
                'destination_iata' => $iata,
                'status' => $status,
                'max_stay_days' => $maxStay,
                'notes' => $notes,
                'source_url' => 'https://www.passportindex.org/',
                'verified_at' => self::WORLD_DATASET_DATE,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        fclose($fh);

        DB::transaction(function () use ($rows): void {
            foreach (array_chunk($rows, 400) as $chunk) {
                VisaRule::query()->upsert(
                    $chunk,
                    ['passport_country', 'destination_country'],
                    ['destination_iata', 'status', 'max_stay_days', 'notes', 'source_url', 'verified_at', 'updated_at']
                );
            }
        });
    }

    /**
     * @return array{0: string, 1: ?int, 2: string}
     */
    private function mapRequirement(string $requirement, string $countryName): array
    {
        $suffix = ' Based on the Passport Index open dataset — always confirm with the official embassy before booking.';
        $req = strtolower($requirement);

        if (ctype_digit($req)) {
            return [VisaRule::STATUS_VISA_FREE, (int) $req, "Visa-free entry to {$countryName} for up to {$req} days.".$suffix];
        }

        return match ($req) {
            'visa free' => [VisaRule::STATUS_VISA_FREE, null, "Visa-free entry to {$countryName}.".$suffix],
            'visa on arrival' => [VisaRule::STATUS_VISA_ON_ARRIVAL, null, "Visa on arrival available in {$countryName}.".$suffix],
            'e-visa' => [VisaRule::STATUS_EVISA, null, "Online eVisa required for {$countryName} before departure.".$suffix],
            'eta' => [VisaRule::STATUS_EVISA, null, "Electronic Travel Authorisation (ETA) required online for {$countryName} before departure.".$suffix],
            default => [VisaRule::STATUS_VISA_REQUIRED, null, "Visa required in advance for {$countryName} via embassy or consulate.".$suffix],
        };
    }

    private function seedCuratedReference(): void
    {
        $airports = [
            // Popular Origins
            ['iata' => 'DXB', 'city' => 'Dubai', 'country_code' => 'AE', 'country_name' => 'United Arab Emirates', 'name' => 'Dubai International Airport', 'is_popular_origin' => true],
            ['iata' => 'AUH', 'city' => 'Abu Dhabi', 'country_code' => 'AE', 'country_name' => 'United Arab Emirates', 'name' => 'Zayed International Airport', 'is_popular_origin' => true],
            ['iata' => 'SHJ', 'city' => 'Sharjah', 'country_code' => 'AE', 'country_name' => 'United Arab Emirates', 'name' => 'Sharjah International Airport', 'is_popular_origin' => true],
            ['iata' => 'DOH', 'city' => 'Doha', 'country_code' => 'QA', 'country_name' => 'Qatar', 'name' => 'Hamad International Airport', 'is_popular_origin' => true],
            ['iata' => 'RUH', 'city' => 'Riyadh', 'country_code' => 'SA', 'country_name' => 'Saudi Arabia', 'name' => 'King Khalid International Airport', 'is_popular_origin' => true],
            ['iata' => 'JED', 'city' => 'Jeddah', 'country_code' => 'SA', 'country_name' => 'Saudi Arabia', 'name' => 'King Abdulaziz International Airport', 'is_popular_origin' => true],
            ['iata' => 'BOM', 'city' => 'Mumbai', 'country_code' => 'IN', 'country_name' => 'India', 'name' => 'Chhatrapati Shivaji Maharaj International Airport', 'is_popular_origin' => true],
            ['iata' => 'DEL', 'city' => 'Delhi', 'country_code' => 'IN', 'country_name' => 'India', 'name' => 'Indira Gandhi International Airport', 'is_popular_origin' => true],
            ['iata' => 'LHR', 'city' => 'London', 'country_code' => 'GB', 'country_name' => 'United Kingdom', 'name' => 'London Heathrow Airport', 'is_popular_origin' => true],
            ['iata' => 'SIN', 'city' => 'Singapore', 'country_code' => 'SG', 'country_name' => 'Singapore', 'name' => 'Singapore Changi Airport', 'is_popular_origin' => true],

            // Popular Weekend & Short-Haul Destinations
            ['iata' => 'TBS', 'city' => 'Tbilisi', 'country_code' => 'GE', 'country_name' => 'Georgia', 'name' => 'Tbilisi International Airport', 'is_popular_origin' => false],
            ['iata' => 'EVN', 'city' => 'Yerevan', 'country_code' => 'AM', 'country_name' => 'Armenia', 'name' => 'Zvartnots International Airport', 'is_popular_origin' => false],
            ['iata' => 'ALA', 'city' => 'Almaty', 'country_code' => 'KZ', 'country_name' => 'Kazakhstan', 'name' => 'Almaty International Airport', 'is_popular_origin' => false],
            ['iata' => 'MCT', 'city' => 'Muscat', 'country_code' => 'OM', 'country_name' => 'Oman', 'name' => 'Muscat International Airport', 'is_popular_origin' => false],
            ['iata' => 'BKK', 'city' => 'Bangkok', 'country_code' => 'TH', 'country_name' => 'Thailand', 'name' => 'Suvarnabhumi Airport', 'is_popular_origin' => false],
            ['iata' => 'CMB', 'city' => 'Colombo', 'country_code' => 'LK', 'country_name' => 'Sri Lanka', 'name' => 'Bandaranaike International Airport', 'is_popular_origin' => false],
            ['iata' => 'MLE', 'city' => 'Male', 'country_code' => 'MV', 'country_name' => 'Maldives', 'name' => 'Velana International Airport', 'is_popular_origin' => false],
            ['iata' => 'KUL', 'city' => 'Kuala Lumpur', 'country_code' => 'MY', 'country_name' => 'Malaysia', 'name' => 'Kuala Lumpur International Airport', 'is_popular_origin' => false],
            ['iata' => 'IST', 'city' => 'Istanbul', 'country_code' => 'TR', 'country_name' => 'Turkey', 'name' => 'Istanbul Airport', 'is_popular_origin' => false],
            ['iata' => 'AMM', 'city' => 'Amman', 'country_code' => 'JO', 'country_name' => 'Jordan', 'name' => 'Queen Alia International Airport', 'is_popular_origin' => false],
            ['iata' => 'DPS', 'city' => 'Bali', 'country_code' => 'ID', 'country_name' => 'Indonesia', 'name' => 'Ngurah Rai International Airport', 'is_popular_origin' => false],
            ['iata' => 'BAH', 'city' => 'Manama', 'country_code' => 'BH', 'country_name' => 'Bahrain', 'name' => 'Bahrain International Airport', 'is_popular_origin' => false],
            ['iata' => 'CAI', 'city' => 'Cairo', 'country_code' => 'EG', 'country_name' => 'Egypt', 'name' => 'Cairo International Airport', 'is_popular_origin' => false],
            ['iata' => 'LCA', 'city' => 'Larnaca', 'country_code' => 'CY', 'country_name' => 'Cyprus', 'name' => 'Larnaca International Airport', 'is_popular_origin' => false],
            ['iata' => 'TIA', 'city' => 'Tirana', 'country_code' => 'AL', 'country_name' => 'Albania', 'name' => 'Tirana International Airport', 'is_popular_origin' => false],
            ['iata' => 'BEG', 'city' => 'Belgrade', 'country_code' => 'RS', 'country_name' => 'Serbia', 'name' => 'Belgrade Nikola Tesla Airport', 'is_popular_origin' => false],
            ['iata' => 'PRG', 'city' => 'Prague', 'country_code' => 'CZ', 'country_name' => 'Czechia', 'name' => 'Vaclav Havel Airport Prague', 'is_popular_origin' => false],
            ['iata' => 'LON', 'city' => 'London (All Airports)', 'country_code' => 'GB', 'country_name' => 'United Kingdom', 'name' => 'London Metropolitan Area', 'is_popular_origin' => false],
            ['iata' => 'CDG', 'city' => 'Paris', 'country_code' => 'FR', 'country_name' => 'France', 'name' => 'Charles de Gaulle Airport', 'is_popular_origin' => false],
            ['iata' => 'SYD', 'city' => 'Sydney', 'country_code' => 'AU', 'country_name' => 'Australia', 'name' => 'Sydney Kingsford Smith Airport', 'is_popular_origin' => false],
            ['iata' => 'MEL', 'city' => 'Melbourne', 'country_code' => 'AU', 'country_name' => 'Australia', 'name' => 'Melbourne Airport', 'is_popular_origin' => false],
            ['iata' => 'NRT', 'city' => 'Tokyo', 'country_code' => 'JP', 'country_name' => 'Japan', 'name' => 'Narita International Airport', 'is_popular_origin' => false],
            ['iata' => 'JFK', 'city' => 'New York', 'country_code' => 'US', 'country_name' => 'United States', 'name' => 'John F. Kennedy International Airport', 'is_popular_origin' => false],
            ['iata' => 'ZRH', 'city' => 'Zurich', 'country_code' => 'CH', 'country_name' => 'Switzerland', 'name' => 'Zurich Airport', 'is_popular_origin' => false],
            ['iata' => 'FCO', 'city' => 'Rome', 'country_code' => 'IT', 'country_name' => 'Italy', 'name' => 'Leonardo da Vinci-Fiumicino Airport', 'is_popular_origin' => false],
            ['iata' => 'BCN', 'city' => 'Barcelona', 'country_code' => 'ES', 'country_name' => 'Spain', 'name' => 'Josep Tarradellas Barcelona-El Prat Airport', 'is_popular_origin' => false],
            ['iata' => 'GYD', 'city' => 'Baku', 'country_code' => 'AZ', 'country_name' => 'Azerbaijan', 'name' => 'Heydar Aliyev International Airport', 'is_popular_origin' => false],
            ['iata' => 'TAS', 'city' => 'Tashkent', 'country_code' => 'UZ', 'country_name' => 'Uzbekistan', 'name' => 'Islam Karimov Tashkent International Airport', 'is_popular_origin' => false],
            ['iata' => 'SGN', 'city' => 'Ho Chi Minh City', 'country_code' => 'VN', 'country_name' => 'Vietnam', 'name' => 'Tan Son Nhat International Airport', 'is_popular_origin' => false],
        ];

        foreach ($airports as $airport) {
            Airport::query()->updateOrCreate(
                ['iata' => $airport['iata']],
                $airport
            );
        }

        $verifiedAt = '2026-11-15';

        $rules = [
            // Indian Passport (IN)
            ['IN', 'TH', 'BKK', 'visa_free', 60, 'Visa-free entry under tourist exemption; confirm return ticket & funds.', 'https://www.thaievisa.go.th/'],
            ['IN', 'MY', 'KUL', 'visa_free', 30, 'Visa-free entry; complete MDAC online before arrival.', 'https://imigresen-online.imi.gov.my/mdac/main'],
            ['IN', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day visa on arrival with hotel booking & IMUGA form.', 'https://immigration.gov.mv/'],
            ['IN', 'KZ', 'ALA', 'visa_free', 14, 'Visa-free up to 14 days per stay.', 'https://www.gov.kz/memleket/entities/mfa'],
            ['IN', 'ID', 'DPS', 'visa_on_arrival', 30, 'Visa on arrival (~500,000 IDR) or e-VOA online.', 'https://molina.imigrasi.go.id/'],
            ['IN', 'LK', 'CMB', 'evisa', 30, 'Online ETA required before departure.', 'https://eta.gov.lk/'],
            ['IN', 'OM', 'MCT', 'evisa', 14, 'GCC residents often eligible for simplified eVisa/VOA; verify residency terms.', 'https://evisa.rop.gov.om/'],
            ['IN', 'GE', 'TBS', 'evisa', 30, 'Georgia eVisa required unless holding valid UAE/US/UK/Schengen visa or residence.', 'https://www.evisa.gov.ge/'],
            ['IN', 'AM', 'EVN', 'evisa', 21, 'Armenia eVisa online or VOA for eligible GCC/US/EU residence holders.', 'https://evisa.mfa.am/'],
            ['IN', 'JO', 'AMM', 'visa_on_arrival', 30, 'VOA available at Queen Alia Airport; Jordan Pass waives fee for 3+ nights.', 'https://international.visitjordan.com/'],
            ['IN', 'BH', 'BAH', 'evisa', 14, 'eVisa online or VOA for eligible GCC residents.', 'https://www.evisa.gov.bh/'],
            ['IN', 'TR', 'IST', 'visa_required', 30, 'Sticker visa required (eVisa only if holding valid US/UK/Schengen/IE visa).', 'https://www.evisa.gov.tr/'],
            ['IN', 'FR', 'CDG', 'visa_required', 90, 'Schengen Type-C visa required before travel.', 'https://france-visas.gouv.fr/'],
            ['IN', 'GB', 'LHR', 'visa_required', 180, 'UK Standard Visitor Visa required prior to travel.', 'https://www.gov.uk/standard-visitor'],
            ['IN', 'CZ', 'PRG', 'visa_required', 90, 'Schengen visa required prior to travel.', 'https://mzv.gov.cz/'],
            ['IN', 'AU', 'SYD', 'visa_required', 90, 'Visitor Visa (Subclass 600) required online before travel; processing typically takes 2-4 weeks.', 'https://immi.homeaffairs.gov.au/visas/getting-a-visa/visa-listing/visitor-600'],
            ['IN', 'AZ', 'GYD', 'evisa', 30, 'ASAN eVisa online (~3 business days standard or urgent 3h processing).', 'https://evisa.gov.az/en/'],
            ['IN', 'UZ', 'TAS', 'evisa', 30, 'Uzbekistan eVisa required online prior to departure.', 'https://e-visa.gov.uz/'],
            ['IN', 'VN', 'SGN', 'evisa', 90, 'Vietnam eVisa online valid up to 90 days.', 'https://evisa.gov.vn/'],
            ['IN', 'JP', 'NRT', 'visa_required', 90, 'Japan tourist eVisa/sticker visa required via embassy/VFS before travel.', 'https://www.mofa.go.jp/j_info/visit/visa/'],
            ['IN', 'US', 'JFK', 'visa_required', 180, 'US B1/B2 Visitor Visa required prior to travel.', 'https://travel.state.gov/content/travel/en/us-visas/tourism-visit/visitor.html'],
            ['IN', 'CH', 'ZRH', 'visa_required', 90, 'Schengen visa required prior to travel.', 'https://www.sem.admin.ch/sem/en/home.html'],
            ['IN', 'IT', 'FCO', 'visa_required', 90, 'Schengen visa required prior to travel.', 'https://vistoperitalia.esteri.it/'],
            ['IN', 'ES', 'BCN', 'visa_required', 90, 'Schengen visa required prior to travel.', 'https://www.exteriores.gob.es/'],

            // Pakistani Passport (PK)
            ['PK', 'MV', 'MLE', 'visa_on_arrival', 30, '30-day visa on arrival with confirmed hotel & return flight.', 'https://immigration.gov.mv/'],
            ['PK', 'QA', 'DOH', 'visa_on_arrival', 30, 'VOA with confirmed Discover Qatar hotel booking & return ticket.', 'https://visitqatar.com/'],
            ['PK', 'LK', 'CMB', 'evisa', 30, 'Online ETA required prior to arrival.', 'https://eta.gov.lk/'],
            ['PK', 'TH', 'BKK', 'evisa', 60, 'Thailand eVisa required before departure.', 'https://www.thaievisa.go.th/'],
            ['PK', 'MY', 'KUL', 'evisa', 30, 'Malaysia eVisa + MDAC arrival card required.', 'https://malaysiavisa.imi.gov.my/'],
            ['PK', 'BH', 'BAH', 'evisa', 14, 'eVisa available online; check GCC residency exemptions.', 'https://www.evisa.gov.bh/'],
            ['PK', 'OM', 'MCT', 'evisa', 14, 'Oman eVisa required; GCC residents have expedited categories.', 'https://evisa.rop.gov.om/'],
            ['PK', 'AZ', 'GYD', 'evisa', 30, 'Azerbaijan ASAN eVisa online prior to travel.', 'https://evisa.gov.az/en/'],
            ['PK', 'UZ', 'TAS', 'evisa', 30, 'Uzbekistan eVisa online.', 'https://e-visa.gov.uz/'],
            ['PK', 'VN', 'SGN', 'evisa', 90, 'Vietnam eVisa online.', 'https://evisa.gov.vn/'],
            ['PK', 'AU', 'SYD', 'visa_required', 90, 'Australia Visitor Visa (Subclass 600) required prior to travel.', 'https://immi.homeaffairs.gov.au/visas/getting-a-visa/visa-listing/visitor-600'],
            ['PK', 'JP', 'NRT', 'visa_required', 90, 'Japan tourist visa required prior to travel.', 'https://www.mofa.go.jp/j_info/visit/visa/'],
            ['PK', 'US', 'JFK', 'visa_required', 180, 'US B1/B2 Visitor Visa required prior to travel.', 'https://travel.state.gov/'],
            ['PK', 'GE', 'TBS', 'visa_required', 30, 'Advance visa required unless holding qualifying residence permit.', 'https://www.geoconsul.gov.ge/'],
            ['PK', 'FR', 'CDG', 'visa_required', 90, 'Schengen visa required.', 'https://france-visas.gouv.fr/'],

            // Philippine Passport (PH)
            ['PH', 'TH', 'BKK', 'visa_free', 60, 'Visa-free tourist entry.', 'https://www.thaievisa.go.th/'],
            ['PH', 'MY', 'KUL', 'visa_free', 30, 'Visa-free up to 30 days; complete MDAC online.', 'https://imigresen-online.imi.gov.my/mdac/main'],
            ['PH', 'ID', 'DPS', 'visa_free', 30, 'ASEAN visa-free entry up to 30 days.', 'https://www.imigrasi.go.id/'],
            ['PH', 'SG', 'SIN', 'visa_free', 30, 'Visa-free entry; submit SG Arrival Card 3 days prior.', 'https://www.ica.gov.sg/'],
            ['PH', 'VN', 'SGN', 'visa_free', 21, 'ASEAN visa-free entry up to 21 days.', 'https://evisa.gov.vn/'],
            ['PH', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA with IMUGA declaration.', 'https://immigration.gov.mv/'],
            ['PH', 'AM', 'EVN', 'evisa', 21, 'Armenia eVisa online prior to travel.', 'https://evisa.mfa.am/'],
            ['PH', 'OM', 'MCT', 'evisa', 14, 'eVisa required; check GCC resident eligibility.', 'https://evisa.rop.gov.om/'],
            ['PH', 'AZ', 'GYD', 'visa_required', 30, 'Embassy visa or qualifying UAE residence VOA rules apply.', 'https://evisa.gov.az/en/'],
            ['PH', 'AU', 'SYD', 'visa_required', 90, 'Australia Visitor Visa (Subclass 600) required prior to travel.', 'https://immi.homeaffairs.gov.au/visas/getting-a-visa/visa-listing/visitor-600'],
            ['PH', 'JP', 'NRT', 'visa_required', 90, 'Japan tourist visa required prior to travel.', 'https://www.mofa.go.jp/j_info/visit/visa/'],
            ['PH', 'FR', 'CDG', 'visa_required', 90, 'Schengen visa required.', 'https://france-visas.gouv.fr/'],

            // UAE Passport (AE)
            ['AE', 'GE', 'TBS', 'visa_free', 365, 'Visa-free entry up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['AE', 'AM', 'EVN', 'visa_free', 180, 'Visa-free entry up to 180 days.', 'https://www.mfa.am/'],
            ['AE', 'TH', 'BKK', 'visa_free', 60, 'Visa-free entry.', 'https://www.thaievisa.go.th/'],
            ['AE', 'MY', 'KUL', 'visa_free', 90, 'Visa-free entry up to 90 days; complete MDAC.', 'https://imigresen-online.imi.gov.my/mdac/main'],
            ['AE', 'TR', 'IST', 'visa_free', 90, 'Visa-free up to 90 days within 180-day period.', 'https://www.mfa.gov.tr/'],
            ['AE', 'FR', 'CDG', 'visa_free', 90, 'Schengen visa-free up to 90 days (verify ETIAS start date).', 'https://travel-europe.europa.eu/'],
            ['AE', 'CZ', 'PRG', 'visa_free', 90, 'Schengen visa-free up to 90 days.', 'https://travel-europe.europa.eu/'],
            ['AE', 'CH', 'ZRH', 'visa_free', 90, 'Schengen visa-free up to 90 days.', 'https://www.sem.admin.ch/'],
            ['AE', 'IT', 'FCO', 'visa_free', 90, 'Schengen visa-free up to 90 days.', 'https://vistoperitalia.esteri.it/'],
            ['AE', 'ES', 'BCN', 'visa_free', 90, 'Schengen visa-free up to 90 days.', 'https://www.exteriores.gob.es/'],
            ['AE', 'AZ', 'GYD', 'visa_free', 90, 'Visa-free entry up to 90 days.', 'https://mfa.gov.az/'],
            ['AE', 'UZ', 'TAS', 'visa_free', 30, 'Visa-free entry up to 30 days.', 'https://e-visa.gov.uz/'],
            ['AE', 'JP', 'NRT', 'visa_free', 30, 'Visa-free up to 30 days for UAE e-passport holders.', 'https://www.mofa.go.jp/j_info/visit/visa/'],
            ['AE', 'GB', 'LHR', 'evisa', 180, 'UK Electronic Travel Authorisation (ETA) required online.', 'https://www.gov.uk/guidance/apply-for-an-electronic-travel-authorisation-eta'],
            ['AE', 'AU', 'SYD', 'visa_required', 90, 'Visitor Visa (Subclass 600) required online before travel.', 'https://immi.homeaffairs.gov.au/visas/getting-a-visa/visa-listing/visitor-600'],
            ['AE', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA.', 'https://immigration.gov.mv/'],

            // UK Passport (GB)
            ['GB', 'GE', 'TBS', 'visa_free', 365, 'Visa-free up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['GB', 'AM', 'EVN', 'visa_free', 180, 'Visa-free up to 180 days.', 'https://www.mfa.am/'],
            ['GB', 'TH', 'BKK', 'visa_free', 60, 'Visa-free entry.', 'https://www.thaievisa.go.th/'],
            ['GB', 'TR', 'IST', 'visa_free', 90, 'Visa-free up to 90 days in 180.', 'https://www.mfa.gov.tr/'],
            ['GB', 'AE', 'DXB', 'visa_on_arrival', 30, 'Free VOA on arrival in UAE.', 'https://u.ae/en/information-and-services/visa-and-emirates-id'],
            ['GB', 'OM', 'MCT', 'visa_free', 14, 'Visa-free up to 14 days with confirmed hotel & return flight.', 'https://evisa.rop.gov.om/'],
            ['GB', 'FR', 'CDG', 'visa_free', 90, 'Schengen 90/180 rule.', 'https://travel-europe.europa.eu/'],
            ['GB', 'JP', 'NRT', 'visa_free', 90, 'Visa-free tourist stay up to 90 days.', 'https://www.mofa.go.jp/j_info/visit/visa/'],
            ['GB', 'VN', 'SGN', 'visa_free', 45, 'Visa-free tourist entry up to 45 days.', 'https://evisa.gov.vn/'],
            ['GB', 'AU', 'SYD', 'evisa', 90, 'Australia eVisitor (Subclass 651) required free online before travel.', 'https://immi.homeaffairs.gov.au/visas/getting-a-visa/visa-listing/evisitor-651'],

            // US Passport (US)
            ['US', 'GE', 'TBS', 'visa_free', 365, 'Visa-free up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['US', 'AM', 'EVN', 'visa_free', 180, 'Visa-free up to 180 days.', 'https://www.mfa.am/'],
            ['US', 'TH', 'BKK', 'visa_free', 60, 'Visa-free entry.', 'https://www.thaievisa.go.th/'],
            ['US', 'MY', 'KUL', 'visa_free', 90, 'Visa-free up to 90 days; complete MDAC.', 'https://imigresen-online.imi.gov.my/mdac/main'],
            ['US', 'AE', 'DXB', 'visa_on_arrival', 30, 'Free 30-day VOA in UAE.', 'https://u.ae/en/information-and-services/visa-and-emirates-id'],
            ['US', 'FR', 'CDG', 'visa_free', 90, 'Schengen 90/180 rule.', 'https://travel-europe.europa.eu/'],
            ['US', 'JP', 'NRT', 'visa_free', 90, 'Visa-free tourist stay up to 90 days.', 'https://www.mofa.go.jp/j_info/visit/visa/'],
            ['US', 'GB', 'LHR', 'evisa', 180, 'UK Electronic Travel Authorisation (ETA) required.', 'https://www.gov.uk/guidance/apply-for-an-electronic-travel-authorisation-eta'],
            ['US', 'AU', 'SYD', 'evisa', 90, 'Australia ETA (Subclass 601) required online before travel.', 'https://immi.homeaffairs.gov.au/visas/getting-a-visa/visa-listing/electronic-travel-authority-601'],

            // Egyptian Passport (EG)
            ['EG', 'JO', 'AMM', 'visa_free', 30, 'Visa-free entry up to 30 days for Egyptian citizens.', 'https://international.visitjordan.com/'],
            ['EG', 'MY', 'KUL', 'visa_free', 90, 'Visa-free entry up to 90 days; complete MDAC online.', 'https://imigresen-online.imi.gov.my/mdac/main'],
            ['EG', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day Visa on Arrival with hotel booking & IMUGA form.', 'https://immigration.gov.mv/'],
            ['EG', 'ID', 'DPS', 'visa_on_arrival', 30, 'Visa on Arrival or e-VOA available online.', 'https://molina.imigrasi.go.id/'],
            ['EG', 'AM', 'EVN', 'evisa', 21, 'Armenia eVisa online or VOA with valid UAE/GCC residency.', 'https://evisa.mfa.am/'],
            ['EG', 'GE', 'TBS', 'evisa', 30, 'Georgia eVisa required unless holding valid UAE/GCC/US/UK/Schengen residency.', 'https://www.evisa.gov.ge/'],
            ['EG', 'AZ', 'GYD', 'evisa', 30, 'ASAN eVisa online; UAE residents also eligible for VOA.', 'https://evisa.gov.az/en/'],
            ['EG', 'UZ', 'TAS', 'evisa', 30, 'Uzbekistan eVisa required online.', 'https://e-visa.gov.uz/'],
            ['EG', 'OM', 'MCT', 'evisa', 14, 'Oman eVisa online; expedited for GCC residents.', 'https://evisa.rop.gov.om/'],
            ['EG', 'TR', 'IST', 'visa_required', 30, 'Embassy visa required (eVisa unlocked if holding valid US/UK/Schengen visa).', 'https://www.evisa.gov.tr/'],
            ['EG', 'FR', 'CDG', 'visa_required', 90, 'Schengen visa required prior to travel.', 'https://france-visas.gouv.fr/'],

            // Jordanian Passport (JO)
            ['JO', 'GE', 'TBS', 'visa_free', 365, 'Visa-free entry up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['JO', 'TR', 'IST', 'visa_free', 90, 'Visa-free entry up to 90 days.', 'https://www.mfa.gov.tr/'],
            ['JO', 'MY', 'KUL', 'visa_free', 90, 'Visa-free entry up to 90 days; submit MDAC.', 'https://imigresen-online.imi.gov.my/mdac/main'],
            ['JO', 'EG', 'CAI', 'visa_free', 30, 'Visa-free entry up to 30 days.', 'https://www.visa2egypt.gov.eg/'],
            ['JO', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA with IMUGA form.', 'https://immigration.gov.mv/'],
            ['JO', 'ID', 'DPS', 'visa_on_arrival', 30, 'VOA or e-VOA online.', 'https://molina.imigrasi.go.id/'],
            ['JO', 'AM', 'EVN', 'evisa', 21, 'Armenia eVisa online prior to travel.', 'https://evisa.mfa.am/'],
            ['JO', 'AZ', 'GYD', 'evisa', 30, 'Azerbaijan ASAN eVisa online.', 'https://evisa.gov.az/en/'],
            ['JO', 'OM', 'MCT', 'visa_free', 14, 'Visa-free up to 14 days with hotel & return ticket.', 'https://evisa.rop.gov.om/'],

            // Lebanese Passport (LB)
            ['LB', 'GE', 'TBS', 'visa_free', 365, 'Visa-free entry up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['LB', 'TR', 'IST', 'visa_free', 90, 'Visa-free entry up to 90 days.', 'https://www.mfa.gov.tr/'],
            ['LB', 'JO', 'AMM', 'visa_free', 30, 'Visa-free entry up to 30 days.', 'https://international.visitjordan.com/'],
            ['LB', 'MY', 'KUL', 'visa_free', 90, 'Visa-free up to 90 days; complete MDAC.', 'https://imigresen-online.imi.gov.my/mdac/main'],
            ['LB', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA.', 'https://immigration.gov.mv/'],
            ['LB', 'AM', 'EVN', 'visa_on_arrival', 21, 'Visa on Arrival or eVisa available.', 'https://evisa.mfa.am/'],
            ['LB', 'OM', 'MCT', 'visa_free', 14, 'Visa-free up to 14 days with hotel & return flight.', 'https://evisa.rop.gov.om/'],

            // Bangladeshi Passport (BD)
            ['BD', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day Visa on Arrival with hotel booking & IMUGA form.', 'https://immigration.gov.mv/'],
            ['BD', 'LK', 'CMB', 'evisa', 30, 'Sri Lanka ETA online prior to departure.', 'https://eta.gov.lk/'],
            ['BD', 'MY', 'KUL', 'evisa', 30, 'Malaysia eVisa + MDAC arrival card required.', 'https://malaysiavisa.imi.gov.my/'],
            ['BD', 'TH', 'BKK', 'evisa', 60, 'Thailand eVisa online prior to travel.', 'https://www.thaievisa.go.th/'],
            ['BD', 'OM', 'MCT', 'evisa', 14, 'Oman eVisa online; check GCC residency eligibility.', 'https://evisa.rop.gov.om/'],
            ['BD', 'GE', 'TBS', 'visa_required', 30, 'Advance visa required unless holding valid UAE/GCC or US/UK/Schengen residency.', 'https://www.geoconsul.gov.ge/'],
            ['BD', 'TR', 'IST', 'visa_required', 30, 'Embassy visa required unless holding valid US/UK/Schengen visa.', 'https://www.evisa.gov.tr/'],

            // Nepali Passport (NP)
            ['NP', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day Visa on Arrival.', 'https://immigration.gov.mv/'],
            ['NP', 'LK', 'CMB', 'evisa', 30, 'Sri Lanka ETA online.', 'https://eta.gov.lk/'],
            ['NP', 'SG', 'SIN', 'visa_free', 30, 'Visa-free entry up to 30 days; submit SG Arrival Card.', 'https://www.ica.gov.sg/'],
            ['NP', 'MY', 'KUL', 'evisa', 30, 'Malaysia eVisa + MDAC online.', 'https://malaysiavisa.imi.gov.my/'],
            ['NP', 'OM', 'MCT', 'evisa', 14, 'Oman eVisa online; GCC residents eligible for expedited entry.', 'https://evisa.rop.gov.om/'],
            ['NP', 'GE', 'TBS', 'visa_required', 30, 'Advance visa required unless holding valid UAE/GCC residency.', 'https://www.geoconsul.gov.ge/'],

            // Sri Lankan Passport (LK)
            ['LK', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA with IMUGA form.', 'https://immigration.gov.mv/'],
            ['LK', 'TH', 'BKK', 'visa_free', 60, 'Visa-free entry up to 60 days.', 'https://www.thaievisa.go.th/'],
            ['LK', 'MY', 'KUL', 'evisa', 30, 'Malaysia eVisa + MDAC required.', 'https://malaysiavisa.imi.gov.my/'],
            ['LK', 'SG', 'SIN', 'visa_free', 30, 'Visa-free entry up to 30 days.', 'https://www.ica.gov.sg/'],
            ['LK', 'ID', 'DPS', 'visa_on_arrival', 30, 'VOA or e-VOA online.', 'https://molina.imigrasi.go.id/'],
            ['LK', 'AZ', 'GYD', 'evisa', 30, 'Azerbaijan ASAN eVisa online.', 'https://evisa.gov.az/en/'],
            ['LK', 'OM', 'MCT', 'evisa', 14, 'Oman eVisa online.', 'https://evisa.rop.gov.om/'],

            // Saudi Passport (SA)
            ['SA', 'AE', 'DXB', 'visa_free', 90, 'GCC freedom of movement; national ID or passport accepted.', 'https://u.ae/'],
            ['SA', 'OM', 'MCT', 'visa_free', 90, 'GCC freedom of movement.', 'https://evisa.rop.gov.om/'],
            ['SA', 'BH', 'BAH', 'visa_free', 90, 'GCC freedom of movement.', 'https://www.evisa.gov.bh/'],
            ['SA', 'GE', 'TBS', 'visa_free', 365, 'Visa-free entry up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['SA', 'AZ', 'GYD', 'visa_on_arrival', 30, '30-day Visa on Arrival or eVisa.', 'https://evisa.gov.az/en/'],
            ['SA', 'TR', 'IST', 'visa_free', 90, 'Visa-free up to 90 days.', 'https://www.mfa.gov.tr/'],
            ['SA', 'TH', 'BKK', 'visa_free', 60, 'Visa-free tourist entry.', 'https://www.thaievisa.go.th/'],
            ['SA', 'MY', 'KUL', 'visa_free', 90, 'Visa-free up to 90 days.', 'https://imigresen-online.imi.gov.my/mdac/main'],
            ['SA', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA.', 'https://immigration.gov.mv/'],
            ['SA', 'GB', 'LHR', 'evisa', 180, 'UK Electronic Travel Authorisation (ETA) online.', 'https://www.gov.uk/guidance/apply-for-an-electronic-travel-authorisation-eta'],
            ['SA', 'EG', 'CAI', 'visa_free', 90, 'Visa-free entry.', 'https://www.visa2egypt.gov.eg/'],

            // Qatari Passport (QA) & Kuwaiti Passport (KW)
            ['QA', 'AE', 'DXB', 'visa_free', 90, 'GCC freedom of movement.', 'https://u.ae/'],
            ['QA', 'GE', 'TBS', 'visa_free', 365, 'Visa-free entry up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['QA', 'TR', 'IST', 'visa_free', 90, 'Visa-free up to 90 days.', 'https://www.mfa.gov.tr/'],
            ['QA', 'TH', 'BKK', 'visa_free', 60, 'Visa-free tourist entry.', 'https://www.thaievisa.go.th/'],
            ['QA', 'AZ', 'GYD', 'visa_on_arrival', 30, '30-day Visa on Arrival.', 'https://evisa.gov.az/en/'],
            ['QA', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA.', 'https://immigration.gov.mv/'],
            ['QA', 'GB', 'LHR', 'evisa', 180, 'UK ETA online.', 'https://www.gov.uk/guidance/apply-for-an-electronic-travel-authorisation-eta'],
            ['KW', 'AE', 'DXB', 'visa_free', 90, 'GCC freedom of movement.', 'https://u.ae/'],
            ['KW', 'GE', 'TBS', 'visa_free', 365, 'Visa-free entry up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['KW', 'TR', 'IST', 'visa_free', 90, 'Visa-free up to 90 days.', 'https://www.mfa.gov.tr/'],
            ['KW', 'TH', 'BKK', 'visa_free', 60, 'Visa-free entry.', 'https://www.thaievisa.go.th/'],
            ['KW', 'AZ', 'GYD', 'visa_on_arrival', 30, '30-day VOA.', 'https://evisa.gov.az/en/'],
            ['KW', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA.', 'https://immigration.gov.mv/'],
            ['KW', 'GB', 'LHR', 'evisa', 180, 'UK ETA online.', 'https://www.gov.uk/guidance/apply-for-an-electronic-travel-authorisation-eta'],

            // Canadian (CA), South African (ZA), Nigerian (NG)
            ['CA', 'GE', 'TBS', 'visa_free', 365, 'Visa-free entry up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['CA', 'TH', 'BKK', 'visa_free', 60, 'Visa-free entry.', 'https://www.thaievisa.go.th/'],
            ['CA', 'TR', 'IST', 'visa_free', 90, 'Visa-free up to 90 days.', 'https://www.mfa.gov.tr/'],
            ['CA', 'AE', 'DXB', 'visa_on_arrival', 30, 'Free 30-day VOA in UAE.', 'https://u.ae/'],
            ['CA', 'OM', 'MCT', 'visa_free', 14, 'Visa-free up to 14 days.', 'https://evisa.rop.gov.om/'],
            ['CA', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA.', 'https://immigration.gov.mv/'],
            ['CA', 'JP', 'NRT', 'visa_free', 90, 'Visa-free up to 90 days.', 'https://www.mofa.go.jp/j_info/visit/visa/'],
            ['CA', 'FR', 'CDG', 'visa_free', 90, 'Schengen 90/180 rule.', 'https://travel-europe.europa.eu/'],
            ['ZA', 'GE', 'TBS', 'visa_free', 365, 'Visa-free entry up to 1 year.', 'https://www.geoconsul.gov.ge/'],
            ['ZA', 'TH', 'BKK', 'visa_free', 60, 'Visa-free entry.', 'https://www.thaievisa.go.th/'],
            ['ZA', 'MY', 'KUL', 'visa_free', 90, 'Visa-free up to 90 days.', 'https://imigresen-online.imi.gov.my/mdac/main'],
            ['ZA', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day VOA.', 'https://immigration.gov.mv/'],
            ['ZA', 'OM', 'MCT', 'visa_free', 14, 'Visa-free up to 14 days.', 'https://evisa.rop.gov.om/'],
            ['ZA', 'TR', 'IST', 'evisa', 30, 'Free online Turkey eVisa.', 'https://www.evisa.gov.tr/'],
            ['NG', 'MV', 'MLE', 'visa_on_arrival', 30, 'Free 30-day Visa on Arrival with hotel booking & IMUGA form.', 'https://immigration.gov.mv/'],
            ['NG', 'QA', 'DOH', 'evisa', 30, 'Hayya eVisa online with confirmed hotel booking.', 'https://hayya.qa/'],
            ['NG', 'OM', 'MCT', 'evisa', 14, 'Oman eVisa online; check GCC resident terms.', 'https://evisa.rop.gov.om/'],
            ['NG', 'GE', 'TBS', 'visa_required', 30, 'Advance visa required unless holding valid UAE/GCC residency.', 'https://www.geoconsul.gov.ge/'],

            // Saudi Arabia (SA / JED) curated rules across 18 nationalities (GCC & Visa unlocks upgrade dynamically)
            ['IN', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock instant Saudi Tourist eVisa/VOA at ksavisa.sa if you hold UAE/GCC Residency (3+ months) or a valid used US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['PK', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA if holding UAE/GCC Residency or valid US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['PH', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA with valid UAE/GCC Residency or US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['EG', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA with valid UAE/GCC Residency or US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['JO', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA with valid UAE/GCC Residency or US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['LB', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA with valid UAE/GCC Residency or US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['BD', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA with valid UAE/GCC Residency or US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['NP', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA with valid UAE/GCC Residency or US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['LK', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA with valid UAE/GCC Residency or US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['ZA', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA with valid UAE/GCC Residency or US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['NG', 'SA', 'JED', 'visa_required', 90, 'Advance Saudi visa required on base passport — OR unlock online Saudi Tourist eVisa/VOA with valid UAE/GCC Residency or US/UK/Schengen visa.', 'https://ksavisa.sa/'],
            ['AE', 'SA', 'JED', 'visa_free', 90, 'GCC citizen freedom of movement — enter with valid Emirates ID or passport.', 'https://ksavisa.sa/'],
            ['QA', 'SA', 'JED', 'visa_free', 90, 'GCC citizen freedom of movement.', 'https://ksavisa.sa/'],
            ['KW', 'SA', 'JED', 'visa_free', 90, 'GCC citizen freedom of movement.', 'https://ksavisa.sa/'],
            ['BH', 'SA', 'JED', 'visa_free', null, 'GCC citizen entry with a valid national ID or passport.', 'https://ksavisa.sa/'],
            ['OM', 'SA', 'JED', 'visa_free', null, 'GCC citizen entry with a valid national ID or passport.', 'https://ksavisa.sa/'],
            ['GB', 'SA', 'JED', 'evisa', 90, 'Eligible for instant Saudi Tourist eVisa or Visa on Arrival (valid 1 year, multiple entry).', 'https://ksavisa.sa/'],
            ['US', 'SA', 'JED', 'evisa', 90, 'Eligible for instant Saudi Tourist eVisa or Visa on Arrival (valid 1 year, multiple entry).', 'https://ksavisa.sa/'],
            ['CA', 'SA', 'JED', 'evisa', 90, 'Eligible for instant Saudi Tourist eVisa or Visa on Arrival (valid 1 year, multiple entry).', 'https://ksavisa.sa/'],

            // UAE (AE / DXB) rules for outbound travelers from Saudi Arabia, Doha, Mumbai, London
            ['SA', 'AE', 'DXB', 'visa_free', 90, 'GCC citizen freedom of movement.', 'https://u.ae/'],
            ['US', 'AE', 'DXB', 'visa_on_arrival', 30, 'Free 30-day UAE Visa on Arrival.', 'https://u.ae/'],
            ['GB', 'AE', 'DXB', 'visa_on_arrival', 30, 'Free 30-day UAE Visa on Arrival.', 'https://u.ae/'],
            ['IN', 'AE', 'DXB', 'visa_required', 14, 'Pre-arranged UAE visa required — OR unlock 14-day UAE VOA with valid US/UK/Schengen visa or residence permit.', 'https://u.ae/'],

            // India (IN / BOM) rules for international travelers from GCC & Europe
            ['AE', 'IN', 'BOM', 'evisa', 30, 'Online India e-Tourist Visa (30-day/1-year) or Visa on Arrival for eligible UAE nationals.', 'https://indianvisaonline.gov.in/'],
            ['SA', 'IN', 'BOM', 'evisa', 30, 'Online India e-Tourist Visa available prior to departure.', 'https://indianvisaonline.gov.in/'],
            ['QA', 'IN', 'BOM', 'evisa', 30, 'Online India e-Tourist Visa available prior to departure.', 'https://indianvisaonline.gov.in/'],
            ['KW', 'IN', 'BOM', 'evisa', 30, 'Online India e-Tourist Visa available prior to departure.', 'https://indianvisaonline.gov.in/'],
            ['GB', 'IN', 'BOM', 'evisa', 30, 'Online India e-Tourist Visa required prior to travel.', 'https://indianvisaonline.gov.in/'],
            ['US', 'IN', 'BOM', 'evisa', 30, 'Online India e-Tourist Visa required prior to travel.', 'https://indianvisaonline.gov.in/'],
            ['CA', 'IN', 'BOM', 'evisa', 30, 'Online India e-Tourist Visa required prior to travel.', 'https://indianvisaonline.gov.in/'],
            ['PH', 'IN', 'BOM', 'evisa', 30, 'Online India e-Tourist Visa available prior to departure.', 'https://indianvisaonline.gov.in/'],
            ['ZA', 'IN', 'BOM', 'evisa', 30, 'Online India e-Tourist Visa available prior to departure.', 'https://indianvisaonline.gov.in/'],
            ['PK', 'IN', 'BOM', 'visa_required', 30, 'Advance bilateral Indian visa required via High Commission prior to travel.', 'https://indianvisaonline.gov.in/'],
        ];

        foreach ($rules as [$passport, $destCountry, $destIata, $status, $maxStay, $notes, $sourceUrl]) {
            VisaRule::query()->updateOrCreate(
                [
                    'passport_country' => $passport,
                    'destination_country' => $destCountry,
                ],
                [
                    'destination_iata' => $destIata,
                    'status' => $status,
                    'max_stay_days' => $maxStay,
                    'notes' => $notes,
                    'source_url' => $sourceUrl,
                    'verified_at' => $verifiedAt,
                ]
            );
        }
    }
}
