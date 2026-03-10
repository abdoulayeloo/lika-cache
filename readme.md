# Lika Cache

![PHP Version Require](https://img.shields.io/packagist/php-v/ablayelo/lika-cache)
![Packagist Version](https://img.shields.io/packagist/v/ablayelo/lika-cache)
![Code Quality](https://github.com/ablayelo/lika-cache/actions/workflows/php-lint.yml/badge.svg)
![License](https://img.shields.io/packagist/l/ablayelo/lika-cache)

Lika Cache est une extension WordPress légère de mise en cache de pages HTML statiques. Elle améliore considérablement la vitesse de votre site en évitant la génération dynamique PHP/MySQL à chaque visite.

## 🚀 Fonctionnalités principales

- **Cache Statique :** Mise en cache automatique des pages sous forme de fichiers HTML statiques.
- **Interception Ultra-Rapide :** Distribution via le drop-in `advanced-cache.php` (avant le chargement du cœur de WordPress).
- **Validation Santé du Site :** En-têtes HTTP conformes (`X-Cache-Enabled: True`, `Cache-Control`, `X-Cache: HIT/MISS`) pour la validation dans l'outil de Santé du site WordPress.
- **Exclusions Intelligentes :** Ne met pas en cache les utilisateurs connectés, les requêtes POST, AJAX, API REST, et les paramètres d'URL (`?query=string`).
- **Compatibilité E-commerce :** Exclut automatiquement les pages sensibles (panier, validation de commande, compte).
- **Purge Automatique :** Le cache est vidé automatiquement lors de la publication, modification, ou suppression d'un contenu.
- **Bouton d'Administration :** Bouton "Vider le cache" accessible directement depuis la barre d'administration avec la taille du cache affichée.

## 📦 Installation via Composer

Lika Cache peut être installé via Composer. Le type du package est défini sur `wordpress-plugin`, il sera donc automatiquement installé dans le dossier `wp-content/plugins/` (à condition d'utiliser `composer/installers` ou similaire).

```bash
composer require ablayelo/lika-cache
```

Après l'installation, allez dans le tableau de bord WordPress et activez l'extension "Lika Cache".

## 🛠 Installation Manuelle

1. Téléchargez la dernière version depuis la page des _Releases_.
2. Extrayez l'archive dans le répertoire `/wp-content/plugins/lika-cache/`.
3. Activez l'extension via le menu "Extensions" dans WordPress.

## ✨ Comment ça marche ?

À l'activation, le plugin :

1. Crée un dossier `/wp-content/cache/lika-cache/` pour stocker les fichiers HTML générés.
2. Copie le fichier `advanced-cache.php` dans `/wp-content/`.
3. Ajoute la constante `define('WP_CACHE', true);` dans votre fichier `wp-config.php`.

Lorsqu'un visiteur charge une page :

- Si un cache existe, `advanced-cache.php` l'envoie en quelques millisecondes et quitte l'exécution.
- S'il n'y a pas de cache, WordPress génère la page normalement, et Lika Cache capture le HTML généré (via output buffering) pour le sauvegarder pour les prochains visiteurs.

## 📝 Licence

Ce projet est sous licence GPL-2.0-or-later. Voir le fichier [LICENSE](LICENSE) pour plus de détails.
