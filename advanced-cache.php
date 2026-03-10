<?php
/**
 * Lika Cache — Drop-in advanced-cache.php
 *
 * Ce fichier est copié automatiquement dans wp-content/ lors de l'activation du plugin.
 * Il est chargé très tôt par WordPress (avant le cœur) grâce à la constante WP_CACHE.
 *
 * Son rôle : intercepter les requêtes et servir directement les fichiers HTML en cache
 * SANS charger le cœur de WordPress, la base de données, ni le thème.
 * Cela permet un temps de réponse extrêmement rapide (quelques millisecondes).
 *
 * @package Lika_Cache
 */

// Sécurité : empêcher l'accès direct hors contexte WordPress.
if ( ! defined( 'ABSPATH' ) ) {
    return;
}

// =============================================================================
//  VÉRIFICATIONS PRÉLIMINAIRES — BYPASS DU CACHE
// =============================================================================

// 1. Ne servir le cache que pour les requêtes GET.
if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
    return;
}

// 2. Ne pas servir le cache si des paramètres d'URL sont présents (query strings).
if ( ! empty( $_GET ) ) {
    return;
}

// 3. Ne pas servir le cache pour les utilisateurs connectés.
//    On vérifie la présence des cookies WordPress d'authentification.
if ( ! empty( $_COOKIE ) ) {
    foreach ( $_COOKIE as $nom_cookie => $valeur_cookie ) {
        // Cookies d'utilisateur connecté.
        if ( 0 === strpos( $nom_cookie, 'wordpress_logged_in_' ) ) {
            return;
        }
        // Cookie d'article protégé par mot de passe.
        if ( 0 === strpos( $nom_cookie, 'wp-postpass_' ) ) {
            return;
        }
        // Cookies WooCommerce (panier actif → contenu dynamique).
        if ( 0 === strpos( $nom_cookie, 'woocommerce_items_in_cart' ) ) {
            return;
        }
        if ( 0 === strpos( $nom_cookie, 'wp_woocommerce_session_' ) ) {
            return;
        }
    }
}

// 4. Ne pas cacher les requêtes AJAX (admin-ajax.php).
$uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
if ( false !== strpos( $uri, 'wp-admin' ) ||
     false !== strpos( $uri, 'admin-ajax.php' ) ||
     false !== strpos( $uri, 'wp-login.php' ) ||
     false !== strpos( $uri, 'wp-cron.php' ) ||
     false !== strpos( $uri, 'wp-json' ) ||
     false !== strpos( $uri, 'xmlrpc.php' ) ) {
    return;
}

// =============================================================================
//  CONSTRUCTION DU CHEMIN DU FICHIER DE CACHE
// =============================================================================

// Récupérer le nom d'hôte et l'URI de la requête.
$host = isset( $_SERVER['HTTP_HOST'] ) ? $_SERVER['HTTP_HOST'] : 'localhost';
// Nettoyer le host : ne garder que les caractères alphanumériques, tirets et points.
$host = preg_replace( '/[^a-zA-Z0-9\-\.]/', '', $host );

// Extraire le chemin de l'URL (sans query string).
$chemin = parse_url( $uri, PHP_URL_PATH );
$chemin = trim( $chemin, '/' );
$chemin = empty( $chemin ) ? '' : $chemin . '/';

// Protection contre les traversées de répertoire.
$chemin = str_replace( '..', '', $chemin );

// Chemin complet du fichier de cache.
$dossier_cache = WP_CONTENT_DIR . '/cache/lika-cache/';
$fichier_cache = $dossier_cache . $host . '/' . $chemin . 'index.html';

// =============================================================================
//  DISTRIBUTION DU CACHE
// =============================================================================

// Durée de vie maximale du cache en secondes (1 heure).
$duree_max = 3600;

// Vérifier si le fichier de cache existe et est encore valide.
if ( file_exists( $fichier_cache ) && is_readable( $fichier_cache ) ) {
    $age = time() - filemtime( $fichier_cache );

    // Vérifier que le cache n'a pas expiré.
    if ( $age < $duree_max ) {
        $restant = $duree_max - $age;

        // =====================================================================
        //  EN-TÊTES HTTP — Nécessaires pour la validation « Santé du site »
        // =====================================================================
        //
        // WordPress vérifie la présence de certains en-têtes HTTP pour détecter
        // un module de mise en cache. Les en-têtes suivants satisfont ce test :
        //
        //  - X-Cache-Enabled: True   → Signal principal pour Santé du site
        //  - Cache-Control            → Directive de cache pour navigateurs/CDNs
        //  - X-Cache: HIT            → Indique que la page provient du cache
        //  - Age                      → Âge du fichier en cache (en secondes)
        //  - Last-Modified            → Date de dernière modification du cache
        //  - ETag                     → Identifiant unique de la version en cache
        //  - Content-Type             → Type MIME du contenu servi
        //
        // =====================================================================

        header( 'Content-Type: text/html; charset=UTF-8' );
        header( 'X-Cache-Enabled: True' );
        header( 'X-Cache: HIT' );
        header( sprintf( 'Cache-Control: public, max-age=%d', $restant ) );
        header( sprintf( 'Age: %d', $age ) );
        header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', filemtime( $fichier_cache ) ) . ' GMT' );
        header( 'ETag: "' . md5_file( $fichier_cache ) . '"' );
        header( 'X-Powered-By: Lika Cache ' );

        // Servir le fichier HTML statique directement, sans charger WordPress.
        readfile( $fichier_cache );
        exit;
    } else {
        // Le cache a expiré : supprimer le fichier obsolète.
        @unlink( $fichier_cache );
    }
}

// Si aucun cache valide n'est trouvé, WordPress continue son chargement normal.
// Le plugin principal (lika-cache.php) se chargera de générer un nouveau cache.
