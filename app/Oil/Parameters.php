<?php

namespace App\Oil;

/**
 * Oil analysis parameters: element names and categories, fluid properties
 * with their usual units, and probable wear sources. Ported from the oil
 * platform's ElementInfo; the sources are possibilities, never diagnoses.
 */
final class Parameters
{
    public const ELEMENTS = [
        'Fe' => 'Iron', 'Cu' => 'Copper', 'Pb' => 'Lead', 'Cr' => 'Chromium', 'Al' => 'Aluminium', 'Sn' => 'Tin',
        'Ni' => 'Nickel', 'Ag' => 'Silver', 'Ti' => 'Titanium', 'V' => 'Vanadium', 'Mn' => 'Manganese',
        'Cd' => 'Cadmium', 'Sb' => 'Antimony', 'W' => 'Tungsten',
        'Si' => 'Silicon', 'Na' => 'Sodium', 'K' => 'Potassium',
        'B' => 'Boron', 'Ca' => 'Calcium', 'Mg' => 'Magnesium', 'Zn' => 'Zinc', 'P' => 'Phosphorus',
        'Mo' => 'Molybdenum', 'Ba' => 'Barium',
    ];

    public const ELEMENT_CATEGORIES = [
        'Si' => 'contaminant', 'Na' => 'contaminant', 'K' => 'contaminant',
        'B' => 'additive', 'Ca' => 'additive', 'Mg' => 'additive', 'Zn' => 'additive',
        'P' => 'additive', 'Mo' => 'additive', 'Ba' => 'additive',
    ];

    /** Fluid properties: label and usual unit. */
    public const PROPERTIES = [
        'visc40' => ['Viscosity @ 40 °C', 'cSt'],
        'visc100' => ['Viscosity @ 100 °C', 'cSt'],
        'vi' => ['Viscosity index', null],
        'tbn' => ['Base number (TBN)', 'mgKOH/g'],
        'an' => ['Acid number (AN)', 'mgKOH/g'],
        'water_ppm' => ['Water', 'ppm'],
        'water_pct' => ['Water', '%'],
        'soot_pct' => ['Soot', '%'],
        'fuel_dilution_pct' => ['Fuel dilution', '%'],
        'glycol_pct' => ['Glycol', '%'],
        'oxidation' => ['Oxidation (FTIR)', 'Abs/cm'],
        'nitration' => ['Nitration (FTIR)', 'Abs/cm'],
        'sulphation' => ['Sulphation (FTIR)', 'Abs/cm'],
        'flash_point' => ['Flash point', '°C'],
        'bdv_kv' => ['Breakdown voltage', 'kV'],
        'ift_mn_m' => ['Interfacial tension', 'mN/m'],
        'rpvot_pct' => ['RPVOT retained', '%'],
        'pq_index' => ['PQ index', null],
    ];

    /** Fluid properties that are contamination rather than fluid condition. */
    public const CONTAMINATION_PROPERTIES = ['water_ppm', 'water_pct', 'fuel_dilution_pct', 'soot_pct', 'glycol_pct'];

    /** Shown first on the reading form; the rest sit under "More". */
    public const COMMON = ['Fe', 'Cu', 'Pb', 'Cr', 'Al', 'Sn', 'Si', 'Na', 'K', 'Ca', 'Zn', 'P', 'visc40', 'visc100', 'tbn', 'an', 'water_ppm', 'water_pct', 'pq_index'];

    public const CATEGORY_LABELS = [
        'wear_metal' => 'Wear metals',
        'contaminant' => 'Contamination',
        'additive' => 'Additives',
        'fluid_property' => 'Fluid condition',
    ];

    private const SOURCES = [
        'diesel_engine' => [
            'Fe' => 'Cylinder liners, camshaft, crankshaft, valve train', 'Cu' => 'Bearing bushings, oil cooler core, thrust washers',
            'Pb' => 'Bearing overlay material', 'Cr' => 'Piston ring plating, hardened shafts', 'Al' => 'Pistons, bearing backing, turbocharger housing',
            'Sn' => 'Bearing overlay, bushings', 'Ni' => 'Valve alloys, turbocharger components',
            'Si' => 'Airborne dirt ingress, silicone sealant, antifoam additive', 'Na' => 'Coolant leak or saltwater ingress', 'K' => 'Coolant leak',
        ],
        'hydraulic' => [
            'Fe' => 'Pump internals, valve spools, cylinder bores', 'Cu' => 'Bushings, oil cooler core, brass fittings',
            'Cr' => 'Rod plating, roller bearings', 'Al' => 'Pump housings, valve bodies',
            'Si' => 'Dirt ingress through breathers, rod seals or reservoir', 'Zn' => 'Anti-wear additive (ZDDP) or galvanised component attack',
        ],
        'gearbox' => [
            'Fe' => 'Gear teeth, shafts, bearing races', 'Cu' => 'Bearing cages, bushings, synchroniser rings',
            'Cr' => 'Bearing races, hardened gear surfaces', 'Si' => 'Dirt ingress via seals or breather', 'Pb' => 'Bearing overlay or leaded bronze components',
        ],
        'compressor' => ['Fe' => 'Rotors, bearings, cylinder walls', 'Cu' => 'Oil cooler core, bearings', 'Si' => 'Intake air filtration bypass'],
        'turbine' => ['Fe' => 'Journal bearings, shaft, piping scale', 'Cu' => 'Bearing cages, cooler tubes', 'Si' => 'Dirt ingress, silicone antifoam'],
        'transformer' => ['Cu' => 'Winding conductors', 'Fe' => 'Core laminations, tank corrosion'],
        'trunnion' => ['Fe' => 'Trunnion journal, bearing liner backing', 'Cu' => 'Bronze bearing liner', 'Sn' => 'White-metal (babbitt) bearing lining', 'Pb' => 'White-metal (babbitt) bearing lining', 'Si' => 'Dust ingress past seals'],
        'motor_bearing' => ['Fe' => 'Rolling element bearing races and balls', 'Cu' => 'Bearing cage', 'Si' => 'Dust ingress past seals'],
    ];

    public static function all(): array
    {
        return array_merge(array_keys(self::ELEMENTS), array_keys(self::PROPERTIES));
    }

    public static function isKnown(string $parameter): bool
    {
        return isset(self::ELEMENTS[$parameter]) || isset(self::PROPERTIES[$parameter]);
    }

    public static function label(string $parameter): string
    {
        if (isset(self::ELEMENTS[$parameter])) {
            return self::ELEMENTS[$parameter].' ('.$parameter.')';
        }

        return self::PROPERTIES[$parameter][0] ?? $parameter;
    }

    public static function category(string $parameter): string
    {
        if (isset(self::ELEMENTS[$parameter])) {
            return self::ELEMENT_CATEGORIES[$parameter] ?? 'wear_metal';
        }

        return in_array($parameter, self::CONTAMINATION_PROPERTIES, true) ? 'contaminant' : 'fluid_property';
    }

    public static function unit(string $parameter): ?string
    {
        return isset(self::ELEMENTS[$parameter]) ? 'ppm' : (self::PROPERTIES[$parameter][1] ?? null);
    }

    public static function source(string $parameter, string $application): ?string
    {
        return self::SOURCES[$application][$parameter] ?? null;
    }

    /** Parameters grouped for the reading form: category => [parameter, ...]. */
    public static function grouped(): array
    {
        $groups = array_fill_keys(array_keys(self::CATEGORY_LABELS), []);
        foreach (self::all() as $parameter) {
            $groups[self::category($parameter)][] = $parameter;
        }

        return $groups;
    }
}
