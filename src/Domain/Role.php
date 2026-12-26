<?php

declare(strict_types=1);

namespace Conges\Domain;

enum Role: string
{
    case Employe = 'employe';
    case ChefService = 'chef_service';
    case ChefDepartement = 'chef_departement';
    case Rh = 'rh';
    case Directeur = 'directeur';

    public function label(): string
    {
        return match ($this) {
            self::Employe => 'Agent',
            self::ChefService => 'Chef de service',
            self::ChefDepartement => 'Chef de département',
            self::Rh => 'Ressources humaines',
            self::Directeur => 'Directeur',
        };
    }

    /** Libellé du niveau de validation : « en attente du … ». */
    public function stageLabel(): string
    {
        return match ($this) {
            self::Employe => 'agent',
            self::ChefService => 'chef de service',
            self::ChefDepartement => 'chef de département',
            self::Rh => 'service des ressources humaines',
            self::Directeur => 'directeur',
        };
    }

    public function isApprover(): bool
    {
        return $this !== self::Employe;
    }

    public function seesAllStaff(): bool
    {
        return $this === self::Rh || $this === self::Directeur;
    }
}
