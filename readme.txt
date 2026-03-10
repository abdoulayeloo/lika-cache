=== Lika Cache ===
Contributors: ablayelo
Tags: cache, performance, speed, page-cache, static-html
Requires at least: 5.6
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Extension légère de mise en cache de pages HTML statiques pour WordPress.

== Description ==

Lika Cache améliore la vitesse de votre site WordPress en générant des fichiers HTML statiques à partir de vos pages dynamiques. Les visiteurs reçoivent directement le fichier HTML sans que WordPress, PHP ou la base de données ne soient sollicités.

**Fonctionnalités principales :**

* Mise en cache automatique des pages sous forme de fichiers HTML statiques.
* Distribution ultra-rapide via le drop-in `advanced-cache.php` (avant le chargement de WordPress).
* En-têtes HTTP conformes pour la validation de l'outil « Santé du site » de WordPress.
* Exclusions intelligentes : utilisateurs connectés, requêtes POST, AJAX, API REST, pages WooCommerce sensibles.
* Purge automatique lors de la publication, mise à jour ou suppression d'un contenu.
* Bouton « Vider le cache » dans la barre d'administration avec affichage de la taille du cache.
* Compatible avec WooCommerce.
* Code léger, sans dépendances externes.

== Installation ==

1. Télécharger le dossier `lika-cache/` et le placer dans `wp-content/plugins/`.
2. Activer le plugin depuis le menu « Extensions » de WordPress.
3. C'est tout ! Le cache est automatiquement actif.

Le plugin va automatiquement :
* Créer le dossier de cache dans `wp-content/cache/lika-cache/`.
* Copier le fichier `advanced-cache.php` dans `wp-content/`.
* Activer la constante `WP_CACHE` dans `wp-config.php`.

== Frequently Asked Questions ==

= Comment vider le cache manuellement ? =

Cliquez sur le bouton « Lika Cache » dans la barre d'administration en haut de votre site, puis sur « Vider tout le cache ».

= Le cache est-il automatiquement purgé ? =

Oui. Le cache est automatiquement vidé lorsque vous publiez, mettez à jour ou supprimez un article, une page ou un Custom Post Type.

= Le plugin est-il compatible avec WooCommerce ? =

Oui. Les pages du panier, de validation de commande et du compte client ne sont jamais mises en cache.

= Que se passe-t-il à la désactivation ? =

Le plugin supprime automatiquement le fichier `advanced-cache.php`, le dossier de cache et désactive la constante `WP_CACHE`.

== Changelog ==

= 1.0.0 =
* Version initiale.
* Génération du cache HTML statique via output buffering.
* Drop-in advanced-cache.php pour la distribution ultra-rapide.
* En-têtes HTTP pour la validation Santé du site.
* Exclusions : utilisateurs connectés, POST, AJAX, REST, WooCommerce.
* Purge automatique et manuelle.
* Bouton dans la barre d'administration.
