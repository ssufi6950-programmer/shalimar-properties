<?php

function property_location_label(string $label): string
{
    $label = trim($label);
    if (preg_match('/\A([0-9]+)\.([0-9]+)\z/', $label, $parts)) {
        return 'P' . $parts[1] . ', S' . $parts[2];
    }

    return ctype_digit($label) ? 'S' . $label : $label;
}

function property_location_view(array $listing, bool $includeSector = false): string
{
    $project = $listing['project'] ?? null;
    if (!$project) {
        return listing_location($listing);
    }

    $sector = $listing['sector'] ?? '';
    $block = $listing['block'] ?? '';
    $sectorLabel = $sector ? property_location_label(cat_label($project, $sector)) : '';
    $blockLabel = $block ? property_location_label(sub_label($project, $sector, $block)) : '';
    $parts = [project_name($project), $blockLabel ?: $sectorLabel, $listing['city'] ?? ''];
    $location = implode(', ', array_filter($parts));

    if ($includeSector && $blockLabel !== '' && $sectorLabel !== '' &&
        !in_array($sectorLabel, explode(', ', $blockLabel), true)) {
        $location .= ' · ' . $sectorLabel;
    }

    return $location;
}
