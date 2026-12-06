<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erreur dont le message est écrit pour l'utilisateur et peut lui être montré tel quel.
 *
 * Le message est un texte source anglais, traduit à la création dans la langue de la requête
 * (lang/fr.json). Une valeur variable passe par `replace` (`:date`), jamais par concaténation :
 * le texte doit rester une clé de traduction fixe.
 *
 * Toute autre exception (SQL, OpenSSL, système de fichiers...) est inattendue : son message
 * peut révéler des détails internes. Elle est journalisée et remplacée par un message générique
 * (voir safeMessage()).
 *
 * `field` (facultatif) désigne le champ de formulaire concerné : le contrôleur peut alors
 * la présenter comme une erreur de validation sur ce champ.
 */
class UserFacingException extends RuntimeException
{
    public const GENERIC = 'An unexpected error occurred. Please try again.';

    /**
     * @param  array<string, string|int>  $replace
     */
    public function __construct(string $message = '', public readonly ?string $field = null, array $replace = [])
    {
        parent::__construct($message === '' ? '' : __($message, $replace));
    }

    /** Message affichable : celui de l'exception si elle est « publique », sinon un message générique. */
    public static function safeMessage(\Throwable $e): string
    {
        return $e instanceof self ? $e->getMessage() : self::generic();
    }

    /** Message générique, dans la langue de la requête. */
    public static function generic(): string
    {
        return __(self::GENERIC);
    }
}
