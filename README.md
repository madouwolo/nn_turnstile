# nn_turnstile : Cloudflare Turnstile pour les commentaires SPIP

Ajoute la vérification anti-robot [Cloudflare Turnstile](https://developers.cloudflare.com/turnstile/) au formulaire de forum (commentaires des articles) de SPIP, **avec validation côté serveur**. Sans clé configurée, le plugin ne fait rien et le forum garde ses protections habituelles (NoSpam, modération).

- SPIP 4.2 à 4.4, plugin `forum` requis.
- Aucune dépendance JavaScript côté site (le script Turnstile est chargé uniquement sur les pages qui affichent le formulaire).
- La clé secrète ne quitte jamais le serveur.

## Installation

1. Copier le dossier dans `plugins/nn_turnstile/` et activer « Cloudflare Turnstile pour les commentaires ».
2. Dans le tableau de bord Cloudflare : **Turnstile › Add widget**, déclarer le domaine du site, mode « Managed ».
3. Fournir les deux clés (voir ci-dessous).

## Configuration

| Nom | Rôle |
|---|---|
| `NN_TURNSTILE_SITEKEY` | Clé de site (publique), affichée dans la page. |
| `NN_TURNSTILE_SECRET` | Clé secrète, utilisée seulement pour l'appel `siteverify`. |

Ordre de lecture : **variable d'environnement** du serveur, sinon **constante PHP** (par exemple dans `config/mes_options.php` ou un fichier `config/api.php` inclus par lui, fermé au web et hors git). Avec le plugin [`nn_cles`](../nn_cles), les deux clés se saisissent aussi dans *Configuration › Clés et services*.

```php
// config/mes_options.php (ou un fichier inclus, jamais versionné)
define('NN_TURNSTILE_SITEKEY', '0x4AAAA…');
define('NN_TURNSTILE_SECRET', '0x4AAAA…');
```

Pour tester sans compte : clés de test officielles de Cloudflare (`1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`). Avec une clé secrète de test, le contrôle du nom d'hôte est ignoré.

## Fonctionnement

- Pipeline `formulaire_fond` : un widget `cf-turnstile` est inséré avant les boutons de chaque `<form>` du formulaire `forum` (saisie et prévisualisation : un jeton par envoi).
- Pipeline `formulaire_verifier` : le jeton est vérifié auprès de `https://challenges.cloudflare.com/turnstile/v0/siteverify` (HTTPS imposé, délai 10 s). Le message est refusé si le jeton manque, est invalide, ne porte pas l'action `commentaire` ou vient d'un autre nom d'hôte que `adresse_site`.
- Refus journalisés dans `tmp/log/nnturnstile.log`.

Formulaires protégés : constante `NNTURNSTILE_FORMULAIRES` dans `nnturnstile_pipelines.php` (par défaut `['forum']`).

## Tests

Définir `NNTURNSTILE_SIMULATEUR` (callable recevant le jeton et renvoyant la réponse décodée de `siteverify`) court-circuite l'appel réseau. À n'utiliser qu'en test.

## Licence

GNU GPL v3 (voir `LICENSE`). Développé pour le journal en ligne Notre Nation.
