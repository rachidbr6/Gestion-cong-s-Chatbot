<?php

declare(strict_types=1);

namespace Conges\Calendar;

/**
 * Fêtes religieuses chargées par le jeu de démonstration. Leur date dépend de
 * l'observation du croissant lunaire : elle est annoncée par le ministère des
 * Habous et des Affaires islamiques, puis saisie ou confirmée par les RH.
 */
final class ReligiousHolidays
{
    /** @return list<array{date: string, label: string, confirmed: bool}> */
    public static function known(): array
    {
        return [
            // 2026 : dates annoncées.
            ['date' => '2026-03-20', 'label' => 'Aïd Al Fitr', 'confirmed' => true],
            ['date' => '2026-03-21', 'label' => '2e jour de l\'Aïd Al Fitr', 'confirmed' => true],
            ['date' => '2026-05-27', 'label' => 'Aïd Al Adha', 'confirmed' => true],
            ['date' => '2026-05-28', 'label' => '2e jour de l\'Aïd Al Adha', 'confirmed' => true],
            ['date' => '2026-06-17', 'label' => '1er Moharram 1448', 'confirmed' => true],
            ['date' => '2026-08-25', 'label' => 'Aïd Al Mawlid', 'confirmed' => true],
            ['date' => '2026-08-26', 'label' => '2e jour de l\'Aïd Al Mawlid', 'confirmed' => true],
            // 2027 : dates prévisionnelles (calcul astronomique), à confirmer.
            ['date' => '2027-03-10', 'label' => 'Aïd Al Fitr', 'confirmed' => false],
            ['date' => '2027-03-11', 'label' => '2e jour de l\'Aïd Al Fitr', 'confirmed' => false],
            ['date' => '2027-05-17', 'label' => 'Aïd Al Adha', 'confirmed' => false],
            ['date' => '2027-05-18', 'label' => '2e jour de l\'Aïd Al Adha', 'confirmed' => false],
            ['date' => '2027-06-07', 'label' => '1er Moharram 1449', 'confirmed' => false],
            ['date' => '2027-08-16', 'label' => 'Aïd Al Mawlid', 'confirmed' => false],
            ['date' => '2027-08-17', 'label' => '2e jour de l\'Aïd Al Mawlid', 'confirmed' => false],
        ];
    }
}
