# Boutique Laravel

Boutique en ligne complète : catalogue, recherche, panier, codes promo, paiement Stripe et PayPal, comptes clients et administration Voyager.

> **Ne pas mettre en ligne en l'état.** Le projet utilise Laravel 6 et des paquets de 2019 qui ont des failles connues, dont CVE-2021-3129. Il sert à apprendre en local.

## Installation

Il faut PHP 7.2 à 7.4, Composer, MySQL et Node.js (une version ancienne peut être nécessaire pour Laravel Mix 4).

1. `composer install`
2. Copier `.env.example` vers `.env`
3. `php artisan key:generate`
4. Remplir `.env` (voir ci-dessous)
5. `php artisan ecommerce:install` : crée les tables et les données de démonstration. **Cette commande efface la base configurée.**
6. `npm install`, puis `npm run dev`
7. `php artisan serve`, puis ouvrir http://localhost:8000

L'administration est à l'adresse `/admin`, avec `admin@admin.com` ou `adminweb@adminweb.com` et le mot de passe choisi dans `ADMIN_PASSWORD`.

## Configuration

| Variable | Rôle |
| --- | --- |
| `APP_URL` | Adresse du site, utilisée par Voyager pour les images |
| `APP_DEBUG` | `false` par défaut ; `true` seulement en local |
| `DB_*` | Connexion MySQL |
| `ADMIN_PASSWORD` | Obligatoire : mot de passe des comptes d'administration |
| `STRIPE_KEY`, `STRIPE_SECRET` | Clés Stripe de test |
| `BT_*` | Facultatif : PayPal via Braintree |
| `ALGOLIA_APP_ID`, `ALGOLIA_SECRET` | Recherche Algolia |
| `MAIL_*` | Envoi des confirmations de commande |

## Tests

```bash
vendor/bin/phpunit
```

## Modifications par rapport à l'original

- prix affichés sans `money_format`, supprimée en PHP 8
- stock et commande enregistrés avec le paiement : un paiement refusé annule tout, et deux clients ne peuvent plus acheter le même dernier article
- limite de stock du panier vérifiée par le serveur
- plus de mot de passe administrateur par défaut
- suppression d'une copie cachée des commandes envoyée à une adresse tierce

## Crédits

Projet d'origine : [drehimself/laravel-ecommerce-example](https://github.com/drehimself/laravel-ecommerce-example). Présentation d'origine : `docs/README-original.md`.

## Licence

Les modifications apportées dans ce dépôt sont sous licence MIT. Le code d'origine a été publié sans fichier de licence : il reste la propriété de son auteur. Voir `LICENSE`.
