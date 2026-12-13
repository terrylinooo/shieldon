<?php

declare(strict_types=1);

namespace Shieldon\Core\Probes;

/**
 * The paths vulnerability scanners try, in groups, as Shieldon ships
 * them: versioned with the package, so an update brings the paths
 * scanners took up since. ProbeCatalogue takes them as they are, or with
 * groups left out and others added (Laravel: shieldon.probes.catalogue,
 * shieldon.probes.extra, and the changes from OFF in
 * shieldon.probes.disabled_groups and enabled_groups).
 *
 * The patterns follow ProbePattern. They are chosen so that no page of an
 * ordinary site is one: a word a site may well use for a page of its own
 * ("backups", "adminer", "actuator") is taken at the root only, where
 * scanners try it, and a route of the app always wins over a pattern.
 * Left out on purpose: /wp-content/uploads/, which old links to a site's
 * images still reach after it moved off WordPress.
 */
final class DefaultCatalogue
{
    /**
     * The groups switched off unless a site switches them on: PHP_FILES
     * takes every script URL, for an app that serves none. A group too
     * likely to take an ordinary site's paths joins it when added, so a
     * site that never chose gets it off; a site's own choices are kept
     * as changes from this list (Laravel: probes.enabled_groups), so they
     * survive a release that adds to it.
     */
    public const OFF = [self::PHP_FILES];

    public const PHP_FILES = 'php_files';

    /**
     * @var array<string, list<string>>
     */
    public const GROUPS = [
        // Secrets, version control and editor files.
        'dotfiles' => [
            '**/.env', '**/.env.*', '**/.git/', '**/.gitconfig', '**/.git-credentials', '**/.svn/', '**/.hg/', '**/.bzr/',
            '**/.ds_store', '**/.aws/', '**/.ssh/', '**/.htpasswd', '**/.htaccess', '**/.npmrc', '**/.docker/',
            '**/.dockercfg', '**/.kube/', '**/.netrc', '**/.pgpass', '**/.my.cnf', '**/.bash_history', '**/.idea/',
            '**/.vscode/', '**/.travis.yml', '**/.gitlab-ci.yml', '**/.circleci/',
        ],
        // Left out on purpose: /wp-content/uploads/, which old links to
        // a site's images still reach after it moved off WordPress.
        'wordpress' => [
            '**/wp-login.php', '**/xmlrpc.php', '**/wp-config*', '**/wp-admin/', '**/wp-includes/',
            '**/wp-content/plugins/', '**/wp-content/themes/', '**/wp-content/debug.log', '**/wp-json/',
            '**/wp-cron.php', '**/wp-signup.php', '**/wp-trackback.php', '**/wp-links-opml.php', '**/wp-load.php',
            '**/wp-settings.php', '**/wp-blog-header.php', '**/wp-mail.php', '**/wp-activate.php',
        ],
        'db_admin' => [
            '**/phpmyadmin*/', '/pma/', '/myadmin/', '**/mysqladmin/', '**/phppgadmin/', '**/adminer*.php',
            '/adminer/', '/dbadmin/', '**/phpminiadmin.php', '**/sqlitemanager/',
        ],
        'server_info' => [
            '**/phpinfo.php', '**/info.php', '**/php_info.php', '**/php-info.php', '**/phpversion.php', '**/test.php',
            '/server-status', '/server-info', '/nginx_status',
        ],
        // Drupal, Joomla, Magento, TYPO3, Umbraco, Bitrix, vTiger.
        'cms' => [
            '/core/install.php', '/core/changelog.txt', '**/sites/default/settings.php', '/administrator/manifests/',
            '/administrator/index.php', '**/configuration.php*', '/app/etc/local.xml', '/app/etc/env.php', '/downloader/',
            '/magento_version', '/typo3/', '/typo3conf/', '/umbraco/', '/bitrix/', '/vtigercrm/',
        ],
        // Debug and admin tools of frameworks. Laravel's (Ignition,
        // Telescope, Horizon, Debugbar) are probes only where they are
        // not installed: once they are, their routes win.
        'frameworks' => [
            '/_ignition/', '/telescope/', '/horizon/', '/_debugbar/', '**/vendor/phpunit/', '**/eval-stdin.php',
            '/actuator/', '/_profiler/', '/_wdt/', '/app_dev.php', '/rails/info/', '/debug/default/view',
            '/debug/pprof/', '/__debug__/', '**/elmah.axd', '**/trace.axd',
        ],
        'config_files' => [
            '/config.json', '/config.php.bak', '/config.php~', '/config.yml', '/config.yaml', '**/web.config',
            '**/appsettings.json', '/docker-compose.yml', '/docker-compose.yaml', '/dockerfile', '/.dockerenv',
            '/sftp-config.json', '/secrets.json', '/database.yml', '**/config/database.yml', '/phpunit.xml',
            '/composer.json', '/composer.lock', '/settings.py',
        ],
        // Archives and dumps at the root, where a careless deploy
        // leaves them, and SQL dumps anywhere.
        'backups' => [
            '**/*.sql', '**/*.sql.gz', '**/*.sql.zip', '**/*.sql.bz2', '**/*.sql.tar.gz', '/*.zip', '/*.tar',
            '/*.tar.gz', '/*.tgz', '/*.rar', '/*.7z', '/*.bak', '/backup/', '/backups/', '**/*.php.bak',
            '**/*.php.old', '**/*.php.save', '**/*.php.swp', '**/*.php~', '**/*.php.orig',
        ],
        'webshells' => [
            '**/shell*.php', '**/cmd.php', '**/c99.php', '**/c100.php', '**/r57.php', '**/wso*.php',
            '**/alfa*.php', '**/b374k*.php', '**/webshell*.php', '**/indoxploit*.php', '**/xleet*.php',
            '**/marijuana.php', '**/bypass.php', '**/tinyfilemanager.php', '**/filemanager.php', '**/fm.php',
        ],
        // Routers and cameras, VPN gateways (Cisco, Fortinet, Pulse,
        // Palo Alto, F5), Exchange, Java app servers (Tomcat, JBoss,
        // WebLogic), Solr.
        'devices' => [
            '/boaform/', '/hnap1/', '/gponform/', '/goform/', '**/cgi-bin/', '/setup.cgi', '/tmunblock.cgi',
            '/+cscoe+/', '/remote/fgt_lang', '/remote/logincheck', '/dana-na/', '/global-protect/', '/mgmt/tm/',
            '/tmui/', '/owa/', '/ecp/', '/manager/html', '/jmx-console/', '/web-console/', '/invoker/', '/wls-wsat/',
            '/_async/', '/solr/admin/', '/stalker_portal/',
        ],
        // Off by default: every script URL, for an app that serves none.
        'php_files' => [
            '**/*.php', '**/*.php3', '**/*.php5', '**/*.php7', '**/*.phtml', '**/*.asp', '**/*.aspx', '**/*.jsp',
            '**/*.cgi', '**/*.pl',
        ],
    ];

    /**
     * The groups but those $off, in their order.
     *
     * @param  list<string>  $off
     * @return array<string, list<string>>
     */
    public static function groups(array $off = self::OFF): array
    {
        return array_diff_key(self::GROUPS, array_flip($off));
    }
}
