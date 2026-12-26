<?php

declare(strict_types=1);

namespace Conges\Domain;

/**
 * Types de congé. Deux familles :
 * - congés soumis à l'accord de la hiérarchie (annuel, récupération,
 *   pèlerinage, sans solde) : circuit chef de service → chef de département → RH ;
 * - congés de droit (maladie, maternité, naissance, événement familial) :
 *   les RH vérifient le justificatif, la hiérarchie est informée.
 */
enum LeaveType: string
{
    case Annuel = 'annuel';
    case Recuperation = 'recuperation';
    case Maladie = 'maladie';
    case Maternite = 'maternite';
    case Naissance = 'naissance';
    case EvenementFamilial = 'evenement_familial';
    case Pelerinage = 'pelerinage';
    case SansSolde = 'sans_solde';

    public function label(): string
    {
        return match ($this) {
            self::Annuel => 'Congé annuel',
            self::Recuperation => 'Récupération (permanence)',
            self::Maladie => 'Congé de maladie',
            self::Maternite => 'Congé de maternité',
            self::Naissance => 'Congé de naissance',
            self::EvenementFamilial => 'Événement familial',
            self::Pelerinage => 'Congé de pèlerinage',
            self::SansSolde => 'Congé sans solde',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Annuel => 'Annuel',
            self::Recuperation => 'Récupération',
            self::Maladie => 'Maladie',
            self::Maternite => 'Maternité',
            self::Naissance => 'Naissance',
            self::EvenementFamilial => 'Événement familial',
            self::Pelerinage => 'Pèlerinage',
            self::SansSolde => 'Sans solde',
        };
    }

    /** Compteur débité à l'approbation, ou null si le congé ne réduit aucun solde. */
    public function debits(): ?string
    {
        return match ($this) {
            self::Annuel => 'annuel',
            self::Recuperation => 'recuperation',
            default => null,
        };
    }

    /** La maternité se compte en jours calendaires (14 semaines), les autres en jours ouvrés. */
    public function countsCalendarDays(): bool
    {
        return $this === self::Maternite;
    }

    public function isHierarchical(): bool
    {
        return match ($this) {
            self::Annuel, self::Recuperation, self::Pelerinage, self::SansSolde => true,
            default => false,
        };
    }

    /** Groupe utilisé dans les statistiques. */
    public function family(): string
    {
        return match ($this) {
            self::Annuel => 'annuel',
            self::Recuperation => 'recuperation',
            self::Maladie => 'maladie',
            default => 'autres',
        };
    }
}
