<?php

namespace App\Support;

/**
 * Coordonnées de contact affichées sur les pages publiques (accueil, vérification publique).
 *
 * Vides par défaut : chaque instance renseigne les siennes (CRYPTOR_CONTACT_EMAIL,
 * CRYPTOR_CONTACT_LOCATION). Sans adresse valide, la section Contact n'est pas affichée.
 */
class PublicContact
{
    /** @return array{email: string, location: string|null}|null */
    public static function toArray(): ?array
    {
        $email = trim((string) config('cryptor.contact.email'));

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $location = trim((string) config('cryptor.contact.location'));

        return [
            'email' => $email,
            'location' => $location === '' ? null : $location,
        ];
    }
}
