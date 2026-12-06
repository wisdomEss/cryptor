/**
 * Traductions de l'interface.
 *
 * L'anglais est la langue source : les textes du code sont en anglais et servent de clés
 * dans lang/<langue>.json, les mêmes fichiers que Laravel (__()). Une clé absente s'affiche
 * telle quelle, donc en anglais. Chaque fichier de langue est un module JavaScript séparé,
 * chargé seulement pour la langue affichée (et mis en cache par le navigateur).
 */
import { readonly, ref, shallowRef } from 'vue';

type Messages = Record<string, string>;
type Replacements = Record<string, string | number>;

const loaders = import.meta.glob<Messages>('../../../lang/*.json', {
    import: 'default',
});

const messages = shallowRef<Messages>({});
const current = ref('');

/** Langue affichée (code ISO : « fr », « en »). */
export const locale = readonly(current);

/** Charge la langue demandée (sans effet si elle est déjà active). */
let requested = '';

export async function setLocale(code: string): Promise<void> {
    if (!code || code === requested) {
        return;
    }

    requested = code;
    const loader = loaders[`../../../lang/${code}.json`];
    const loaded = loader ? await loader() : {};

    // Deux changements rapprochés : seule la dernière langue demandée s'applique,
    // même si son fichier arrive avant celui de la précédente.
    if (code !== requested) {
        return;
    }

    messages.value = loaded;
    current.value = code;
    document.documentElement.lang = code;
}

/**
 * Traduit un texte source anglais. Remplacements à la manière de Laravel :
 * t(':first–:last of :total', { first: 1, last: 15, total: 120 }) ; `:Name` met une majuscule,
 * `:NAME` met tout en majuscules.
 */
export function t(key: string, replace: Replacements = {}): string {
    let text = messages.value[key] ?? key;

    // Les noms les plus longs d'abord, comme Laravel : `:names` avant `:name`.
    const entries = Object.entries(replace).sort(
        ([a], [b]) => b.length - a.length,
    );

    for (const [name, raw] of entries) {
        const value = String(raw);
        const capitalized = name.charAt(0).toUpperCase() + name.slice(1);
        text = text
            .replaceAll(`:${name.toUpperCase()}`, value.toUpperCase())
            .replaceAll(
                `:${capitalized}`,
                value.charAt(0).toUpperCase() + value.slice(1),
            )
            .replaceAll(`:${name}`, value);
    }

    return text;
}

/**
 * Traduction avec pluriel, au format de Laravel (trans_choice) : « singulier|pluriel ».
 * La forme dépend des règles de la langue : en français 0 et 1 sont au singulier,
 * en anglais seul 1 l'est. `:count` est remplacé par le nombre.
 *
 * tc(':count key found|:count keys found', total)
 */
export function tc(
    key: string,
    count: number,
    replace: Replacements = {},
): string {
    const forms = t(key, { count, ...replace }).split('|');
    const one =
        new Intl.PluralRules(current.value || 'en').select(count) === 'one';

    return (one ? forms[0] : (forms[1] ?? forms[0])).trim();
}

/**
 * Date (et heure) dans la langue affichée, et non dans celle du navigateur.
 * Une valeur vide donne une chaîne vide.
 */
export function formatDateTime(
    value: string | number | Date | null | undefined,
    options: Intl.DateTimeFormatOptions = {
        dateStyle: 'medium',
        timeStyle: 'short',
    },
): string {
    if (value === null || value === undefined || value === '') {
        return '';
    }

    return new Intl.DateTimeFormat(current.value || 'en', options).format(
        new Date(value),
    );
}

/** Libellé d'un type de vérification (valeur de `verification_type`). */
export function verificationTypeLabel(type: string): string {
    const labels: Record<string, string> = {
        hash: t('Document fingerprint'),
        signature: t('Signature'),
        certificate: t('Certificate'),
        timestamp: t('Timestamp'),
        auto: t('Automatic'),
        manual: t('Manual'),
        external: t('External signature'),
    };

    return labels[type] ?? type;
}

/**
 * Libellé de l'état d'une signature vérifiée : « Révoquée » (signature ou clé révoquée), « Expirée », « Supprimée » ou « Signataire non confirmé » quand le serveur
 * l'indique (`signature_status`), sinon « Valide » / « Invalide ».
 */
export function signatureStatusLabel(valid: boolean, status?: string): string {
    if (status === 'revoked' || status === 'key_revoked') {
        return t('Revoked');
    }

    if (status === 'expired') {
        return t('Expired');
    }

    if (status === 'deleted') {
        return t('Deleted');
    }

    if (status === 'untrusted') {
        return t('Unconfirmed signer');
    }

    return valid ? t('Valid') : t('Invalid');
}
