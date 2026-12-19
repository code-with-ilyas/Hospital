<?php

namespace App\Support;

use App\Models\Medicine;
use App\Models\Patient;

/**
 * Matches a patient's recorded allergies against a medicine before
 * dispensing. Checks the medicine's allergy group, known cross-reactive
 * groups (e.g. Penicillin → Amoxicillin/Ampicillin) and direct name matches.
 */
class AllergyChecker
{
    /** group => member names/tokens that belong to it */
    public const GROUPS = [
        'penicillin' => ['penicillin', 'amoxicillin', 'ampicillin', 'co-amoxiclav', 'co amoxiclav', 'augmentin', 'flucloxacillin', 'piperacillin', 'benzylpenicillin'],
        'cephalosporin' => ['cephalosporin', 'cefixime', 'ceftriaxone', 'cefuroxime', 'cephalexin', 'cefotaxime'],
        'sulfa' => ['sulfa', 'sulfonamide', 'sulfamethoxazole', 'co-trimoxazole', 'cotrimoxazole'],
        'nsaid' => ['nsaid', 'ibuprofen', 'diclofenac', 'aspirin', 'ketorolac', 'naproxen'],
        'macrolide' => ['macrolide', 'azithromycin', 'clarithromycin', 'erythromycin'],
        'quinolone' => ['quinolone', 'ciprofloxacin', 'levofloxacin', 'moxifloxacin'],
    ];

    /** Groups that cross-react: allergy to key group also flags value groups. */
    public const CROSS = [
        'penicillin' => ['cephalosporin'],
    ];

    /**
     * Returns the matched allergy term when the medicine conflicts with the
     * patient's allergies, or null when it is safe.
     */
    public static function conflict(?Patient $patient, ?Medicine $medicine, ?string $medicineName = null): ?string
    {
        $allergies = trim((string) $patient?->allergies);
        if (! $patient || $allergies === '') {
            return null;
        }

        $allergyText = mb_strtolower($allergies);
        $medText = mb_strtolower(trim(($medicine?->name ?? '').' '.($medicine?->generic_name ?? '').' '.($medicineName ?? '')));
        $group = $medicine?->allergy_group ? mb_strtolower(trim($medicine->allergy_group)) : null;

        // 1) The medicine's own allergy group is named in the allergy text,
        //    or any member of that group is.
        if ($group) {
            if (str_contains($allergyText, $group)) {
                return $group;
            }
            foreach (self::GROUPS[$group] ?? [] as $member) {
                if (str_contains($allergyText, $member)) {
                    return $member;
                }
            }
            // Cross-reactivity (e.g. Penicillin allergy → cephalosporin med).
            foreach (self::CROSS as $allergyGroup => $crossGroups) {
                if (in_array($group, $crossGroups, true) && str_contains($allergyText, $allergyGroup)) {
                    return $allergyGroup;
                }
            }
        }

        // 2) The allergy text names a group whose member is this medicine.
        foreach (self::GROUPS as $g => $members) {
            $allergyHasGroup = str_contains($allergyText, $g)
                || collect($members)->contains(fn ($m) => str_contains($allergyText, $m));
            if (! $allergyHasGroup) {
                continue;
            }
            foreach ($members as $member) {
                if ($medText !== '' && str_contains($medText, $member)) {
                    return $member;
                }
            }
        }

        // 3) Direct token match: an allergy word appears in the medicine name.
        foreach (preg_split('/[,;\/]|\band\b/i', $allergyText) ?: [] as $token) {
            $token = trim($token);
            if (mb_strlen($token) >= 4 && $medText !== '' && str_contains($medText, $token)) {
                return $token;
            }
        }

        return null;
    }
}
