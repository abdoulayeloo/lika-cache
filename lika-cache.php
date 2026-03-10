<?php
/**
 * Plugin Name: Lika Cache
 * Plugin URI:  https://github.com/ablayelo/lika-cache
 * Description: Extension légère de mise en cache de pages HTML statiques pour WordPress. Améliore la vitesse du site en évitant la génération dynamique PHP/MySQL à chaque visite.
 * Version:     1.0.0
 * Author:      Ablaye Lo
 * Author URI:  https://ablayelo.com
 * License:     GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: lika-cache
 * Domain Path: /languages
 * Requires at least: 5.6
 * Requires PHP: 7.4
 */

// Sécurité : empêcher l'accès direct au fichier.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Classe principale du plugin Lika Cache.
 *
 * Gère la génération du cache, la distribution des pages statiques,
 * les en-têtes HTTP, les exclusions, la purge automatique et manuelle.
 */
class Lika_Cache {

    /**
     * Version du plugin.
     */
    const VERSION = '1.0.0';

    /**
     * Chemin absolu du dossier de cache.
     * Exemple : /var/www/html/wp-content/cache/lika-cache/
     *
     * @var string
     */
    private $cache_dir;

    /**
     * Durée de vie du cache en secondes (1 heure par défaut).
     *
     * @var int
     */
    private $cache_max_age = 3600;

    /**
     * Instance unique (Singleton).
     *
     * @var Lika_Cache|null
     */
    private static $instance = null;

    /**
     * Récupère l'instance unique du plugin.
     *
     * @return Lika_Cache
     */
    public static function get_instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructeur : initialise les chemins et enregistre les hooks WordPress.
     */
    private function __construct() {
        // Définir le chemin du dossier de cache.
        $this->cache_dir = WP_CONTENT_DIR . '/cache/lika-cache/';

        // --- Hooks de mise en cache ---
        // Capturer la sortie HTML après le chargement du template.
        add_action( 'template_redirect', array( $this, 'demarrer_mise_en_cache' ), -1 );

        // --- Hooks de purge automatique ---
        // Purger le cache lorsqu'un contenu est publié, mis à jour ou supprimé.
        add_action( 'save_post',              array( $this, 'purger_cache_auto' ) );
        add_action( 'delete_post',            array( $this, 'purger_cache_auto' ) );
        add_action( 'transition_post_status',  array( $this, 'purger_lors_transition_statut' ), 10, 3 );
        // Purger aussi lors de la mise à jour des commentaires ou des options du thème.
        add_action( 'comment_post',           array( $this, 'purger_cache_auto' ) );
        add_action( 'edit_comment',           array( $this, 'purger_cache_auto' ) );
        add_action( 'wp_update_nav_menu',     array( $this, 'purger_cache_auto' ) );
        add_action( 'switch_theme',           array( $this, 'purger_cache_complet' ) );
        add_action( 'customize_save_after',   array( $this, 'purger_cache_complet' ) );

        // --- Hooks d'interface admin ---
        // Ajouter le bouton « Vider le cache » dans la barre d'administration.
        add_action( 'admin_bar_menu', array( $this, 'ajouter_bouton_admin_bar' ), 100 );
        // Traiter la demande de purge manuelle.
        add_action( 'admin_init', array( $this, 'traiter_purge_manuelle' ) );
        // Afficher un message de confirmation après la purge.
        add_action( 'admin_notices', array( $this, 'afficher_notice_purge' ) );

        // --- En-têtes HTTP ---
        // Ajouter les en-têtes HTTP de cache sur toutes les pages front-end.
        add_action( 'send_headers', array( $this, 'envoyer_entetes_cache' ) );
    }

    // =========================================================================
    //  ACTIVATION / DÉSACTIVATION DU PLUGIN
    // =========================================================================

    /**
     * Actions exécutées lors de l'activation du plugin.
     *
     * - Crée le dossier de cache s'il n'existe pas.
     * - Copie le fichier advanced-cache.php dans wp-content/.
     * - Active la constante WP_CACHE dans wp-config.php.
     */
    public static function activer() {
        $instance = self::get_instance();

        // Créer le dossier de cache avec les permissions appropriées.
        if ( ! is_dir( $instance->cache_dir ) ) {
            wp_mkdir_p( $instance->cache_dir );
        }

        // Ajouter un fichier index.php vide pour la sécurité.
        $index_file = $instance->cache_dir . 'index.php';
        if ( ! file_exists( $index_file ) ) {
            file_put_contents( $index_file, "<?php\n// Silence is golden.\n" );
        }

        // Copier le drop-in advanced-cache.php dans wp-content/.
        $source      = plugin_dir_path( __FILE__ ) . 'advanced-cache.php';
        $destination = WP_CONTENT_DIR . '/advanced-cache.php';
        if ( file_exists( $source ) ) {
            copy( $source, $destination );
        }

        // Activer WP_CACHE dans wp-config.php.
        $instance->activer_wp_cache( true );
    }

    /**
     * Actions exécutées lors de la désactivation du plugin.
     *
     * - Supprime le fichier advanced-cache.php.
     * - Vide et supprime le dossier de cache.
     * - Désactive WP_CACHE dans wp-config.php.
     */
    public static function desactiver() {
        $instance = self::get_instance();

        // Supprimer le drop-in advanced-cache.php.
        $dropin = WP_CONTENT_DIR . '/advanced-cache.php';
        if ( file_exists( $dropin ) ) {
            @unlink( $dropin );
        }

        // Vider le cache puis supprimer le dossier.
        $instance->purger_cache_complet();
        if ( is_dir( $instance->cache_dir ) ) {
            @rmdir( $instance->cache_dir );
        }

        // Désactiver WP_CACHE dans wp-config.php.
        $instance->activer_wp_cache( false );
    }

    /**
     * Active ou désactive la constante WP_CACHE dans wp-config.php.
     *
     * @param bool $activer True pour activer, false pour désactiver.
     */
    private function activer_wp_cache( $activer ) {
        $config_file = ABSPATH . 'wp-config.php';

        // Vérifier que le fichier est accessible en écriture.
        if ( ! is_writable( $config_file ) ) {
            return;
        }

        $contenu = file_get_contents( $config_file );
        if ( false === $contenu ) {
            return;
        }

        // Supprimer toute ligne existante définissant WP_CACHE.
        $contenu = preg_replace(
            "/\n?\s*define\s*\(\s*['\"]WP_CACHE['\"]\s*,\s*(true|false)\s*\)\s*;\s*\/?\/?.*$/m",
            '',
            $contenu
        );

        // Si on active, insérer la constante juste après l'ouverture <?php.
        if ( $activer ) {
            $contenu = preg_replace(
                '/^(<\?php)/i',
                "<?php\ndefine( 'WP_CACHE', true ); // Ajouté par Lika Cache",
                $contenu
            );
        }

        file_put_contents( $config_file, $contenu );
    }

    // =========================================================================
    //  GÉNÉRATION DU CACHE (OUTPUT BUFFERING)
    // =========================================================================

    /**
     * Démarre la mise en cache via output buffering.
     *
     * Vérifie d'abord toutes les conditions d'exclusion avant de lancer
     * la capture de la sortie HTML.
     */
    public function demarrer_mise_en_cache() {
        // Ne pas cacher si les conditions d'exclusion sont remplies.
        if ( $this->doit_contourner_cache() ) {
            return;
        }

        // Vérifier si une version en cache existe et est encore valide.
        $fichier_cache = $this->obtenir_chemin_cache();
        if ( file_exists( $fichier_cache ) ) {
            $age = time() - filemtime( $fichier_cache );
            if ( $age < $this->cache_max_age ) {
                // La page en cache est encore valide : elle sera servie par advanced-cache.php.
                // On ajoute juste l'en-tête X-Cache: HIT (le drop-in s'en occupe normalement).
                return;
            }
        }

        // Démarrer l'output buffering pour capturer le HTML généré.
        ob_start( array( $this, 'sauvegarder_cache' ) );
    }

    /**
     * Callback d'output buffering : sauvegarde le HTML capturé dans un fichier.
     *
     * @param string $contenu Le contenu HTML de la page.
     * @return string Le contenu HTML non modifié.
     */
    public function sauvegarder_cache( $contenu ) {
        // Ne sauvegarder que si le contenu est significatif (au moins une balise HTML).
        if ( strlen( $contenu ) < 100 || false === strpos( $contenu, '</html>' ) ) {
            return $contenu;
        }

        // Ne pas sauvegarder les pages d'erreur.
        if ( is_404() ) {
            return $contenu;
        }

        $fichier_cache = $this->obtenir_chemin_cache();
        $dossier       = dirname( $fichier_cache );

        // Créer le sous-dossier si nécessaire.
        if ( ! is_dir( $dossier ) ) {
            wp_mkdir_p( $dossier );
        }

        // Ajouter un commentaire HTML indiquant que la page est mise en cache.
        $timestamp = gmdate( 'Y-m-d H:i:s' );
        $signature = "\n<!-- Page mise en cache par Lika Cache le {$timestamp} UTC -->";
        $contenu_cache = $contenu . $signature;

        // Écrire le fichier de cache de manière atomique (écriture temporaire + renommage).
        $fichier_temp = $fichier_cache . '.tmp';
        if ( false !== file_put_contents( $fichier_temp, $contenu_cache, LOCK_EX ) ) {
            rename( $fichier_temp, $fichier_cache );
        }

        return $contenu;
    }

    // =========================================================================
    //  RÈGLES D'EXCLUSION (BYPASS)
    // =========================================================================

    /**
     * Vérifie si la requête courante doit contourner le cache.
     *
     * @return bool True si le cache doit être contourné.
     */
    private function doit_contourner_cache() {
        // 1. Ne pas cacher les requêtes POST.
        if ( 'GET' !== $_SERVER['REQUEST_METHOD'] ) {
            return true;
        }

        // 2. Ne pas cacher pour les utilisateurs connectés.
        if ( is_user_logged_in() ) {
            return true;
        }

        // 3. Ne pas cacher les requêtes avec des paramètres d'URL (query strings).
        if ( ! empty( $_GET ) ) {
            return true;
        }

        // 4. Ne pas cacher les requêtes AJAX.
        if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
            return true;
        }

        // 5. Ne pas cacher les requêtes CRON.
        if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
            return true;
        }

        // 6. Ne pas cacher les requêtes API REST.
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            return true;
        }

        // 7. Ne pas cacher les requêtes XML-RPC.
        if ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) {
            return true;
        }

        // 8. Ne pas cacher le tableau de bord ou le login.
        if ( is_admin() || $this->est_page_login() ) {
            return true;
        }

        // 9. Ne pas cacher les pages 404, les flux RSS, ou les résultats de recherche.
        if ( is_404() || is_feed() || is_search() ) {
            return true;
        }

        // 10. Ne pas cacher les pages sensibles WooCommerce / e-commerce.
        if ( $this->est_page_sensible() ) {
            return true;
        }

        // 11. Vérifier les cookies de bypass courants (ex: commentaire récent, WooCommerce).
        if ( $this->a_cookies_bypass() ) {
            return true;
        }

        return false;
    }

    /**
     * Vérifie si la page courante est une page de connexion.
     *
     * @return bool
     */
    private function est_page_login() {
        $script = isset( $_SERVER['SCRIPT_NAME'] ) ? $_SERVER['SCRIPT_NAME'] : '';
        return ( false !== strpos( $script, 'wp-login.php' ) || false !== strpos( $script, 'wp-register.php' ) );
    }

    /**
     * Vérifie si la page courante est une page sensible à ne pas cacher.
     * (Panier, validation de commande, réinitialisation de mot de passe, etc.)
     *
     * @return bool
     */
    private function est_page_sensible() {
        // Compatibilité WooCommerce : ne pas cacher le panier, le checkout ou le compte.
        if ( function_exists( 'is_cart' ) && is_cart() ) {
            return true;
        }
        if ( function_exists( 'is_checkout' ) && is_checkout() ) {
            return true;
        }
        if ( function_exists( 'is_account_page' ) && is_account_page() ) {
            return true;
        }

        // Page de réinitialisation de mot de passe.
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';
        if ( false !== strpos( $uri, 'wp-login.php' ) && false !== strpos( $uri, 'action=lostpassword' ) ) {
            return true;
        }

        return false;
    }

    /**
     * Vérifie si des cookies indiquant un état dynamique sont présents.
     * (ex: panier WooCommerce, commentaire en attente, etc.)
     *
     * @return bool
     */
    private function a_cookies_bypass() {
        if ( empty( $_COOKIE ) ) {
            return false;
        }

        // Liste des préfixes/noms de cookies qui empêchent la mise en cache.
        $cookies_bypass = array(
            'wordpress_logged_in_',
            'comment_author_',
            'wp-postpass_',
            'woocommerce_items_in_cart',
            'woocommerce_cart_hash',
            'wp_woocommerce_session_',
        );

        foreach ( $_COOKIE as $nom => $valeur ) {
            foreach ( $cookies_bypass as $prefixe ) {
                if ( 0 === strpos( $nom, $prefixe ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    // =========================================================================
    //  CHEMIN DU FICHIER DE CACHE
    // =========================================================================

    /**
     * Génère le chemin du fichier de cache pour l'URL courante.
     *
     * Convertit l'URL en chemin de fichier :
     * https://example.com/mon-article/ → wp-content/cache/lika-cache/example.com/mon-article/index.html
     *
     * @return string Chemin absolu du fichier de cache.
     */
    private function obtenir_chemin_cache() {
        $host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_file_name( $_SERVER['HTTP_HOST'] ) : 'localhost';
        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '/';

        // Nettoyer l'URI et la convertir en chemin de dossier.
        $uri = parse_url( $uri, PHP_URL_PATH );
        $uri = trim( $uri, '/' );
        $uri = empty( $uri ) ? '' : $uri . '/';

        // Sécuriser le chemin (empêcher les traversées de dossiers).
        $uri = str_replace( '..', '', $uri );

        return $this->cache_dir . $host . '/' . $uri . 'index.html';
    }

    // =========================================================================
    //  EN-TÊTES HTTP (VALIDATION SANTÉ DU SITE)
    // =========================================================================

    /**
     * Envoie les en-têtes HTTP de cache sur les pages front-end.
     *
     * Ces en-têtes sont nécessaires pour que WordPress détecte la présence
     * d'un module de mise en cache dans l'outil « Santé du site ».
     *
     * En-têtes envoyés :
     * - X-Cache-Enabled: True  → Indique qu'un système de cache est actif.
     * - Cache-Control           → Définit les directives de cache pour les navigateurs/CDNs.
     * - X-Cache: HIT ou MISS  → Indique si la page provient du cache ou non.
     * - Last-Modified           → Date de dernière modification du fichier cache.
     * - ETag                    → Identifiant unique de la version en cache.
     */
    public function envoyer_entetes_cache() {
        // Ne pas modifier les en-têtes dans l'admin ou pour les utilisateurs connectés.
        if ( is_admin() || is_user_logged_in() ) {
            return;
        }

        // --- En-tête obligatoire pour la validation « Santé du site » ---
        header( 'X-Cache-Enabled: True' );

        $fichier_cache = $this->obtenir_chemin_cache();

        if ( file_exists( $fichier_cache ) ) {
            // La page est en cache.
            $age      = time() - filemtime( $fichier_cache );
            $restant  = max( 0, $this->cache_max_age - $age );

            header( 'X-Cache: HIT' );
            header( sprintf( 'Cache-Control: public, max-age=%d', $restant ) );
            header( 'Age: ' . $age );
            header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', filemtime( $fichier_cache ) ) . ' GMT' );
            header( 'ETag: "' . md5_file( $fichier_cache ) . '"' );
        } else {
            // Pas de cache pour cette page (première visite ou cache expiré).
            header( 'X-Cache: MISS' );
            header( sprintf( 'Cache-Control: public, max-age=%d', $this->cache_max_age ) );
        }
    }

    // =========================================================================
    //  PURGE DU CACHE (AUTOMATIQUE)
    // =========================================================================

    /**
     * Purge automatique du cache lors de la sauvegarde ou suppression d'un contenu.
     *
     * Appelée via les hooks save_post, delete_post, comment_post, etc.
     * Effectue une purge complète pour garantir la cohérence du site.
     *
     * @param int $post_id Identifiant du contenu (optionnel, non utilisé ici).
     */
    public function purger_cache_auto( $post_id = 0 ) {
        // Ignorer les sauvegardes automatiques et les révisions.
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( $post_id && wp_is_post_revision( $post_id ) ) {
            return;
        }

        $this->purger_cache_complet();
    }

    /**
     * Purge du cache lors d'un changement de statut d'un article.
     *
     * @param string  $nouveau_statut Le nouveau statut de l'article.
     * @param string  $ancien_statut  L'ancien statut de l'article.
     * @param WP_Post $post           L'objet article.
     */
    public function purger_lors_transition_statut( $nouveau_statut, $ancien_statut, $post ) {
        // Purger si l'article passe de/vers un statut public.
        if ( 'publish' === $nouveau_statut || 'publish' === $ancien_statut ) {
            $this->purger_cache_complet();
        }
    }

    /**
     * Supprime tous les fichiers du dossier de cache de manière récursive.
     */
    public function purger_cache_complet() {
        if ( ! is_dir( $this->cache_dir ) ) {
            return;
        }

        $this->supprimer_dossier_recursif( $this->cache_dir );

        // Recréer le dossier racine du cache après la purge.
        wp_mkdir_p( $this->cache_dir );

        // Recréer le fichier index.php de sécurité.
        file_put_contents( $this->cache_dir . 'index.php', "<?php\n// Silence is golden.\n" );
    }

    /**
     * Supprime récursivement le contenu d'un dossier.
     *
     * @param string $dossier Chemin absolu du dossier à vider.
     */
    private function supprimer_dossier_recursif( $dossier ) {
        if ( ! is_dir( $dossier ) ) {
            return;
        }

        $fichiers = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator( $dossier, RecursiveDirectoryIterator::SKIP_DOTS ),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ( $fichiers as $fichier ) {
            if ( $fichier->isDir() ) {
                @rmdir( $fichier->getRealPath() );
            } else {
                @unlink( $fichier->getRealPath() );
            }
        }
    }

    // =========================================================================
    //  PURGE MANUELLE (ADMIN BAR)
    // =========================================================================

    /**
     * Ajoute un bouton « Vider le cache » dans la barre d'administration WordPress.
     *
     * Visible pour les administrateurs uniquement.
     *
     * @param WP_Admin_Bar $admin_bar Instance de la barre d'admin.
     */
    public function ajouter_bouton_admin_bar( $admin_bar ) {
        // Seuls les administrateurs peuvent vider le cache.
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // Calculer la taille du cache pour l'afficher.
        $taille = $this->calculer_taille_cache();

        $admin_bar->add_node( array(
            'id'    => 'lika-cache-purge',
            'title' => sprintf(
                '<span class="ab-icon dashicons dashicons-performance" style="margin-top:2px;"></span> Lika Cache (%s)',
                $taille
            ),
            'href'  => wp_nonce_url( admin_url( 'admin.php?action=lika_cache_purge' ), 'lika_cache_purge_nonce' ),
            'meta'  => array(
                'title' => __( 'Cliquer pour vider le cache Lika Cache', 'lika-cache' ),
            ),
        ) );

        // Sous-menu : bouton de purge.
        $admin_bar->add_node( array(
            'id'     => 'lika-cache-purge-all',
            'parent' => 'lika-cache-purge',
            'title'  => '🗑️ Vider tout le cache',
            'href'   => wp_nonce_url( admin_url( 'admin.php?action=lika_cache_purge' ), 'lika_cache_purge_nonce' ),
        ) );
    }

    /**
     * Calcule la taille totale du dossier de cache (format lisible).
     *
     * @return string Taille formatée (ex: "1.2 Mo").
     */
    private function calculer_taille_cache() {
        if ( ! is_dir( $this->cache_dir ) ) {
            return '0 Ko';
        }

        $taille = 0;
        $fichiers = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator( $this->cache_dir, RecursiveDirectoryIterator::SKIP_DOTS )
        );

        foreach ( $fichiers as $fichier ) {
            if ( $fichier->isFile() ) {
                $taille += $fichier->getSize();
            }
        }

        if ( $taille < 1024 ) {
            return $taille . ' o';
        } elseif ( $taille < 1048576 ) {
            return round( $taille / 1024, 1 ) . ' Ko';
        } else {
            return round( $taille / 1048576, 1 ) . ' Mo';
        }
    }

    /**
     * Traite la requête de purge manuelle déclenchée par le bouton de la barre d'admin.
     *
     * Vérifie le nonce de sécurité, purge le cache, puis redirige avec un message de confirmation.
     */
    public function traiter_purge_manuelle() {
        if ( ! isset( $_GET['action'] ) || 'lika_cache_purge' !== $_GET['action'] ) {
            return;
        }

        // Vérifier le nonce de sécurité.
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( $_GET['_wpnonce'], 'lika_cache_purge_nonce' ) ) {
            wp_die( __( 'Action non autorisée.', 'lika-cache' ) );
        }

        // Vérifier les permissions.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( __( 'Vous n\'avez pas les droits suffisants pour effectuer cette action.', 'lika-cache' ) );
        }

        // Purger le cache.
        $this->purger_cache_complet();

        // Sauver un transient pour afficher la notification de succès.
        set_transient( 'lika_cache_purged', true, 30 );

        // Rediriger vers la page précédente.
        $redirect = wp_get_referer();
        if ( ! $redirect ) {
            $redirect = admin_url();
        }
        wp_safe_redirect( $redirect );
        exit;
    }

    /**
     * Affiche une notice de confirmation après la purge manuelle du cache.
     */
    public function afficher_notice_purge() {
        if ( get_transient( 'lika_cache_purged' ) ) {
            delete_transient( 'lika_cache_purged' );
            ?>
            <div class="notice notice-success is-dismissible">
                <p>
                    <strong>Lika Cache :</strong>
                    <?php esc_html_e( 'Le cache a été vidé avec succès.', 'lika-cache' ); ?>
                </p>
            </div>
            <?php
        }
    }
}

// =============================================================================
//  INITIALISATION DU PLUGIN
// =============================================================================

// Enregistrer les hooks d'activation et de désactivation.
register_activation_hook( __FILE__, array( 'Lika_Cache', 'activer' ) );
register_deactivation_hook( __FILE__, array( 'Lika_Cache', 'desactiver' ) );

// Initialiser le plugin après le chargement de WordPress.
add_action( 'plugins_loaded', array( 'Lika_Cache', 'get_instance' ) );
