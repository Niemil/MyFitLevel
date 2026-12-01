<?php
declare(strict_types=1);

/**
 * Extra animals for Fito. Every animal is the same body and head with a new fur palette,
 * new ears and tail, and a few head extras (antlers, horns, beak, mask), so all gear fits all of them.
 * Coordinates are in head space (the 240 x 300 drawing, head around 120,100).
 */

const FITO_SPECIES_FUR = [
    'moose'   => ['#85623f', '#4d3520', '#a37e55', '#70502f', '#d6bf99', '#b19a74'],
    'gorilla' => ['#5a5d6b', '#2a2c36', '#767a89', '#454856', '#a0a4b2', '#6d7180'],
    'eagle'   => ['#7a5632', '#3f2a17', '#97704a', '#664624', '#ffffff', '#dfe2e8'],
    'bison'   => ['#6f4c38', '#3a2418', '#8c6650', '#5b3b29', '#cba98a', '#a98466'],
];

/** Returns parts to swap in or add: ears, tail, behind (before the head shape), front (before the eyes), over (after the face). */
function fito_species_parts(string $sp, string $id): array
{
    $fur = 'url(#ftFur-' . $id . ')';
    $furL = 'url(#ftFurL-' . $id . ')';
    $light = 'url(#ftLight-' . $id . ')';
    $none = '';
    switch ($sp) {
        case 'moose':
            $ant = static fn(string $c): string =>
                '<path d="M78 62Q58 54 40 34Q30 22 12 24L20 12L4 6L26 -2L24 -12L44 -4L54 -14L62 2L82 -6L84 16Q100 30 96 52Z" fill="' . $c . '"/>'
                . '<path d="M40 34Q36 14 44 -4M58 20L70 2" stroke="#6e5a3c" stroke-width="2.4" stroke-linecap="round" fill="none" opacity=".55"/>';
            return [
                'earL' => '<g class="f-earL"><path d="M64 96Q24 92 14 70Q36 66 68 80Z" fill="' . $fur . '"/><path d="M58 90Q34 86 26 74Q42 74 62 84Z" fill="#3a2a1a" opacity=".75"/></g>',
                'earR' => '<g class="f-earR"><path d="M176 96Q216 92 226 70Q204 66 172 80Z" fill="' . $fur . '"/><path d="M182 90Q206 86 214 74Q198 74 178 84Z" fill="#3a2a1a" opacity=".75"/></g>',
                'tail' => '<g class="f-tail"><path d="M176 236Q202 230 198 214Q186 224 172 224Z" fill="' . $light . '"/></g>',
                'behind' => $ant('#d9c79c') . '<g transform="translate(240 0) scale(-1 1)">' . $ant('#d9c79c') . '</g>',
                'front' => '',
                'over' => '<path d="M92 118Q120 104 148 118Q156 150 120 170Q84 150 92 118Z" fill="' . $fur . '"/>'
                    . '<path d="M100 132Q120 124 140 132Q142 156 120 164Q98 156 100 132Z" fill="#6b4a30"/><ellipse cx="110" cy="146" rx="3.4" ry="5" fill="#1b120b"/><ellipse cx="130" cy="146" rx="3.4" ry="5" fill="#1b120b"/>'
                    . '<path d="M112 170Q120 196 128 170Z" fill="' . $fur . '"/>',
            ];
        case 'gorilla':
            return [
                'earL' => '<g class="f-earL"><circle cx="54" cy="104" r="13" fill="' . $fur . '"/><circle cx="54" cy="104" r="7" fill="#3a3c47"/></g>',
                'earR' => '<g class="f-earR"><circle cx="186" cy="104" r="13" fill="' . $fur . '"/><circle cx="186" cy="104" r="7" fill="#3a3c47"/></g>',
                'tail' => '<g class="f-tail"></g>',
                'behind' => '',
                'front' => '<ellipse cx="120" cy="120" rx="76" ry="46" fill="' . $fur . '"/>'
                    . '<path d="M60 80Q120 20 180 80Q188 100 164 96Q120 80 76 96Q52 100 60 80Z" fill="' . $fur . '"/><path d="M104 40Q120 30 136 40Q132 54 120 50Q108 54 104 40Z" fill="' . $furL . '" opacity=".7"/>'
                    . '<path d="M82 98Q120 84 158 98Q170 132 146 152Q120 162 94 152Q70 132 82 98Z" fill="#8d8793"/><path d="M82 98Q120 84 158 98Q170 132 146 152Q120 162 94 152Q70 132 82 98Z" fill="none" stroke="#1c1d25" stroke-opacity=".5" stroke-width="2.4"/>',
                'over' => '<path d="M84 90Q120 74 156 90L156 98Q120 84 84 98Z" fill="#2a2c36"/>'
                    . '<path d="M104 122Q120 116 136 122Q138 140 120 144Q102 140 104 122Z" fill="#5b5e6c"/><ellipse cx="113" cy="128" rx="3" ry="4" fill="#15161c"/><ellipse cx="127" cy="128" rx="3" ry="4" fill="#15161c"/>'
                    . '<path d="M104 150Q120 158 136 150" stroke="#15161c" stroke-width="3" stroke-linecap="round" fill="none"/>',
            ];
        case 'eagle':
            return [
                'earL' => '<g class="f-earL"><path d="M66 70L56 38L84 56Z" fill="' . $light . '"/></g>',
                'earR' => '<g class="f-earR"><path d="M174 70L184 38L156 56Z" fill="' . $light . '"/></g>',
                'tail' => '<g class="f-tail"><path d="M168 240L214 214L226 226L196 252Z" fill="' . $fur . '"/><path d="M168 244L216 236L220 252L174 256Z" fill="#f4f4f4"/><path d="M164 236L204 196L218 204L184 244Z" fill="' . $furL . '"/></g>',
                'behind' => '',
                'front' => '<path d="M54 84Q120 28 186 84Q196 118 170 138Q120 150 70 138Q44 118 54 84Z" fill="' . $light . '"/>',
                'over' => '<path d="M100 98Q120 90 140 98Q152 132 122 168Q116 172 112 164Q90 134 100 98Z" fill="#f2b81c"/>'
                    . '<path d="M104 104Q120 98 136 104Q142 120 128 138Q120 146 112 134Q100 120 104 104Z" fill="#ffd54a"/>'
                    . '<path d="M112 168Q120 182 126 164Q122 172 118 160Z" fill="#c98a0a"/><ellipse cx="112" cy="116" rx="2.6" ry="4" fill="#8a5d0a"/><ellipse cx="128" cy="116" rx="2.6" ry="4" fill="#8a5d0a"/>'
                    . '<path d="M96 148Q120 160 144 148" stroke="#c98a0a" stroke-width="2.4" stroke-linecap="round" fill="none" opacity=".8"/>',
            ];
        case 'bison':
            $horn = static fn(): string =>
                '<path d="M62 74Q30 70 22 42Q20 28 30 22Q28 40 48 52Q60 58 72 60Z" fill="#efe3c8"/><path d="M30 22Q24 30 30 44" stroke="#2a2118" stroke-width="3" stroke-linecap="round" fill="none"/>';
            return [
                'earL' => '<g class="f-earL"><path d="M62 94Q36 94 30 108Q50 114 70 106Z" fill="' . $fur . '"/></g>',
                'earR' => '<g class="f-earR"><path d="M178 94Q204 94 210 108Q190 114 170 106Z" fill="' . $fur . '"/></g>',
                'tail' => '<g class="f-tail"><path d="M176 236Q214 232 212 196" stroke="' . $fur . '" stroke-width="7" stroke-linecap="round" fill="none"/><path d="M204 190Q216 176 222 200Q214 214 204 206Z" fill="#2a1a10"/></g>',
                'behind' => '<path d="M52 72Q36 112 54 150Q72 176 120 180Q168 176 186 150Q204 112 188 72Q170 40 120 40Q70 40 52 72Z" fill="#43291b"/>'
                    . $horn() . '<g transform="translate(240 0) scale(-1 1)">' . $horn() . '</g>',
                'front' => '<path d="M70 52Q120 28 170 52Q176 76 160 84Q120 70 80 84Q64 76 70 52Z" fill="#43291b"/>',
                'over' => '<path d="M96 120Q120 108 144 120Q150 150 120 164Q90 150 96 120Z" fill="#8c6650"/>'
                    . '<ellipse cx="111" cy="138" rx="3.4" ry="4.6" fill="#1b120b"/><ellipse cx="129" cy="138" rx="3.4" ry="4.6" fill="#1b120b"/>'
                    . '<path d="M98 168Q120 214 142 168Q120 182 98 168Z" fill="#43291b"/>',
            ];
    }
    return [];
}
