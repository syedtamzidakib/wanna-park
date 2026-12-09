<?php
/**
 * Loaded by every partner page after bootstrap: requires an approved partner and works out
 * which car parks they own and which one is currently selected (?facility= or last used).
 *
 * Provides: $user, $partner, $facilities (all owned), $facilityIds, $approvedFacilities, $facility (selected, approved or null)
 */
$user = require_role('partner');
$partner = Partner::current();
$facilities = Facility::forPartner((int) $partner['id']);
$facilityIds = array_map(static fn ($f) => (int) $f['id'], $facilities);
$approvedFacilities = array_values(array_filter($facilities, static fn ($f) => $f['status'] === 'approved'));

$wantFacility = input_int('facility') ?: (int) ($_SESSION['partner_facility'] ?? 0);
$facility = null;
foreach ($approvedFacilities as $f) {
    if ((int) $f['id'] === $wantFacility) {
        $facility = $f;
    }
}
$facility = $facility ?? ($approvedFacilities[0] ?? null);
if ($facility) {
    $_SESSION['partner_facility'] = (int) $facility['id'];
}

/** A small facility switcher (GET form). */
function partner_facility_switcher(array $approved, ?array $current, array $keep = []): string
{
    if (count($approved) < 2) {
        return $current ? '<span class="tag">' . icon('building', 14) . ' ' . e($current['name']) . '</span>' : '';
    }
    $h = '<form method="get" class="row">';
    foreach ($keep as $k => $v) {
        $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    $h .= '<select class="input input-sm" name="facility" data-autosubmit aria-label="Car park">';
    foreach ($approved as $f) {
        $h .= '<option value="' . (int) $f['id'] . '"' . ($current && (int) $current['id'] === (int) $f['id'] ? ' selected' : '') . '>' . e($f['name']) . '</option>';
    }
    return $h . '</select></form>';
}
