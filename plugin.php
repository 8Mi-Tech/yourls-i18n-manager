<?php
/*
Plugin Name: I18N Manager Plugin
Plugin URI: https://github.com/8Mi-Tech/yourls-i18n-manager
Description: I18N Manager is a MultiLanguage System
Version: 1.1
Author: 8Mi-Tech
Author URI: https://8mi.ink
*/

if ( !defined( 'YOURLS_ABSPATH' ) ) die();

function i18n_manager_load_languages() {
    $jsonPath = dirname( __FILE__ ) . '/languages.json';
    if ( !is_readable( $jsonPath ) ) {
        return array();
    }
    $decoded = json_decode( file_get_contents( $jsonPath ), true );
    return is_array( $decoded ) ? $decoded : array();
}

function i18n_manager_is_valid_lang_code( $code, $languages ) {
    if ( !is_string( $code ) || preg_match( '/^[a-zA-Z0-9_-]+$/', $code ) !== 1 ) {
        return false;
    }
    foreach ( $languages as $item ) {
        if ( isset( $item['code'] ) && $item['code'] === $code ) {
            return true;
        }
    }
    return false;
}

function i18n_manager_esc( $value ) {
    return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' );
}

function i18n_manager_safe_url( $url ) {
    if ( !is_string( $url ) ) {
        return '#';
    }
    $scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
    if ( filter_var( $url, FILTER_VALIDATE_URL ) === false || !in_array( $scheme, array( 'http', 'https' ), true ) ) {
        return '#';
    }
    return $url;
}

yourls_add_action( 'plugins_loaded', 'i18n_manager_set_language' );
function i18n_manager_set_language() {
    global $yourls_locale;
    $browserLang = current( explode( ',', isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '' ) );
    $matchedCode = '';
    $json_languages = i18n_manager_load_languages();
    foreach ( $json_languages as $json_language ) {
        if ( isset( $json_language['aliases'] ) && is_array( $json_language['aliases'] ) && in_array( $browserLang, $json_language['aliases'], true ) ) {
            $matchedCode = $json_language['code'];
            break;
        }
    }
    if ( $matchedCode !== '' && preg_match( '/^[a-zA-Z0-9_-]+$/', $matchedCode ) === 1 ) {
        $langFilePath = YOURLS_ABSPATH . '/user/languages/' . $matchedCode . '.mo';
        if ( file_exists( $langFilePath ) && is_readable( $langFilePath ) && ( !is_link( $langFilePath ) || ( is_readable( readlink( $langFilePath ) ) && filesize( $langFilePath ) > 60 ) ) ) {
            $yourls_locale = is_link( $langFilePath ) ? pathinfo( readlink( $langFilePath ), PATHINFO_FILENAME ) : $matchedCode;
        }
    }
    if ( !isset( $yourls_locale ) || $yourls_locale === '' ) {
        $yourls_locale = 'en_US';
    }
    if ( !defined( 'YOURLS_LANG' ) ) {
        define( 'YOURLS_LANG', $yourls_locale );
    }
    return $yourls_locale;
}

yourls_add_action( 'plugins_loaded', 'i18n_manager_plugin_loaded' );
function i18n_manager_plugin_loaded() {
    yourls_load_custom_textdomain( 'i18n_manager', dirname( __FILE__ ) . '/languages' );
    if ( $_SERVER['REQUEST_METHOD'] === 'POST' && isset( $_GET['page'] ) && $_GET['page'] === 'i18n-manager' ) {
        i18n_manager_process_request();
    } else {
        yourls_register_plugin_page( 'i18n-manager', yourls__( 'I18N Manager', 'i18n_manager' ), 'i18n_manager_html' );
    }
}

function i18n_manager_rename_file( $lang_code, $old_ext, $new_ext, $languages ) {
    if ( !i18n_manager_is_valid_lang_code( $lang_code, $languages ) ) {
        return array( 'success' => false, 'message' => 'Invalid language code' );
    }
    $languagesFolderPath = __DIR__ . '/../../languages/';
    $safeCode = basename( $lang_code );
    $sourceFile = $languagesFolderPath . $safeCode . '.' . $old_ext;
    $targetFile = $languagesFolderPath . $safeCode . '.' . $new_ext;
    if ( !file_exists( $sourceFile ) ) {
        return array( 'success' => false, 'message' => yourls__( 'Action Failure, Please refresh the page and try again', 'i18n_manager' ) );
    }
    if ( rename( $sourceFile, $targetFile ) ) {
        return array( 'success' => true, 'message' => yourls__( 'Action Success', 'i18n_manager' ), 'refresh' => true );
    }
    return array( 'success' => false, 'message' => yourls__( 'Action Failure, Please refresh the page and try again', 'i18n_manager' ) );
}

function i18n_manager_find_json( $jsonData, $name, $key ) {
    foreach ( $jsonData as $item ) {
        if ( isset( $item['code'] ) && $item['code'] === $name ) {
            return isset( $item[$key] ) ? $item[$key] : null;
        }
    }
    return null;
}

function i18n_manager_curl_getfile( $type, $url, $filename = null, $aliases = null ) {
    if ( !is_string( $url ) || filter_var( $url, FILTER_VALIDATE_URL ) === false || strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) ) !== 'https' ) {
        return array( 'success' => false, 'result' => false, 'message' => 'Invalid or non-HTTPS download URL' );
    }

    $languagesFolderPath = __DIR__ . '/../../languages/';
    $ch = curl_init( $url );
    curl_setopt( $ch, CURLOPT_RETURNTRANSFER, true );
    curl_setopt( $ch, CURLOPT_MAXREDIRS, 5 );
    curl_setopt( $ch, CURLOPT_FOLLOWLOCATION, true );
    curl_setopt( $ch, CURLOPT_AUTOREFERER, true );
    curl_setopt( $ch, CURLOPT_CONNECTTIMEOUT, 10 );
    curl_setopt( $ch, CURLOPT_TIMEOUT, 30 );
    curl_setopt( $ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS );
    curl_setopt( $ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTPS );
    curl_setopt( $ch, CURLOPT_SSL_VERIFYPEER, true );
    curl_setopt( $ch, CURLOPT_SSL_VERIFYHOST, 2 );
    curl_setopt( $ch, CURLOPT_USERAGENT, isset( $_SERVER['HTTP_USER_AGENT'] ) ? $_SERVER['HTTP_USER_AGENT'] : 'YOURLS-I18N-Manager/1.1' );

    $fileContent = curl_exec( $ch );
    $curlErr = curl_errno( $ch ) ? curl_error( $ch ) : '';
    $httpCode = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
    curl_close( $ch );

    if ( $curlErr !== '' ) {
        return array( 'success' => false, 'result' => false, 'message' => yourls__( 'Curl Error', 'i18n_manager' ) . ': ' . $curlErr );
    }
    if ( $httpCode !== 200 ) {
        return array( 'success' => false, 'result' => false, 'message' => 'HTTP Error: ' . $httpCode );
    }
    if ( empty( $fileContent ) ) {
        return array( 'success' => false, 'result' => false, 'message' => 'Downloaded content is empty' );
    }

    if ( $type === 'update-json' ) {
        $decoded = json_decode( $fileContent, true );
        if ( !is_array( $decoded ) ) {
            return array( 'success' => false, 'result' => false, 'message' => 'Invalid JSON format' );
        }
        $path = __DIR__ . '/languages.json';
        if ( file_put_contents( $path, $fileContent, LOCK_EX ) === false ) {
            return array( 'success' => false, 'result' => false, 'message' => 'Failed to write languages.json' );
        }
        return array( 'success' => true, 'result' => true, 'message' => yourls__( 'Update JSON Complete', 'i18n_manager' ), 'refresh' => true );
    }

    if ( $type === 'download' ) {
        if ( !is_string( $filename ) || preg_match( '/^[a-zA-Z0-9_-]+$/', $filename ) !== 1 ) {
            return array( 'success' => false, 'result' => false, 'message' => 'Invalid filename' );
        }
        $safeName = basename( $filename );
        $pathBase = $languagesFolderPath . $safeName;
        $path = file_exists( $pathBase . '.disabled' ) ? $pathBase . '.disabled' : $pathBase . '.mo';

        if ( file_put_contents( $path, $fileContent, LOCK_EX ) === false ) {
            return array( 'success' => false, 'result' => false, 'message' => 'Failed to write language file' );
        }

        if ( is_array( $aliases ) ) {
            $originalDir = getcwd();
            if ( chdir( $languagesFolderPath ) ) {
                foreach ( $aliases as $alias ) {
                    if ( is_string( $alias ) && preg_match( '/^[a-zA-Z0-9_-]+$/', $alias ) === 1 && $alias !== $safeName ) {
                        $aliasFile = basename( $alias ) . '.mo';
                        if ( !file_exists( $aliasFile ) && !is_link( $aliasFile ) ) {
                            symlink( $safeName . '.mo', $aliasFile );
                        }
                    }
                }
                if ( $originalDir !== false ) {
                    chdir( $originalDir );
                }
            }
        }
        return array( 'success' => true, 'result' => true, 'message' => yourls__( 'Download/Update Complete', 'i18n_manager' ), 'refresh' => true );
    }

    return array( 'success' => false, 'result' => false, 'message' => 'Unknown action' );
}

function i18n_manager_process_request() {
    if ( function_exists( 'yourls_maybe_require_auth' ) ) {
        yourls_maybe_require_auth();
    }
    if ( isset( $_POST['nonce'] ) && yourls_verify_nonce( 'i18n-manager' ) ) {
        ob_start();
        ob_end_clean();
        header( 'Content-Type: application/json; charset=UTF-8' );

        $json_languages = i18n_manager_load_languages();

        if ( isset( $_POST['enabled'] ) ) {
            echo json_encode( i18n_manager_rename_file( $_POST['enabled'], 'disabled', 'mo', $json_languages ) );
            exit;
        }

        if ( isset( $_POST['disabled'] ) ) {
            echo json_encode( i18n_manager_rename_file( $_POST['disabled'], 'mo', 'disabled', $json_languages ) );
            exit;
        }

        if ( isset( $_POST['download'] ) ) {
            if ( $_POST['download'] === 'update-all' ) {
                $languagesFolderPath = __DIR__ . '/../../languages/';
                $files = scandir( $languagesFolderPath );
                $count_success = 0;
                $count_failure = 0;
                if ( is_array( $files ) ) {
                    foreach ( $files as $file ) {
                        if ( $file === '.' || $file === '..' ) {
                            continue;
                        }
                        $fullPath = $languagesFolderPath . $file;
                        $fileInfo = pathinfo( $file );
                        if ( isset( $fileInfo['extension'] ) && $fileInfo['extension'] === 'mo' && !is_link( $fullPath ) ) {
                            $code = $fileInfo['filename'];
                            if ( i18n_manager_is_valid_lang_code( $code, $json_languages ) ) {
                                $res = i18n_manager_curl_getfile(
                                    'download',
                                    i18n_manager_find_json( $json_languages, $code, 'url' ),
                                    $code,
                                    i18n_manager_find_json( $json_languages, $code, 'aliases' )
                                );
                                if ( !empty( $res['result'] ) ) {
                                    $count_success++;
                                } else {
                                    $count_failure++;
                                }
                            }
                        }
                    }
                }
                echo json_encode( array(
                    'success' => true,
                    'message' => yourls__( 'Update All Language Complete', 'i18n_manager' ) . ', ' . yourls__( 'Success', 'i18n_manager' ) . ': ' . $count_success . ' ' . yourls__( 'Error', 'i18n_manager' ) . ': ' . $count_failure,
                    'refresh' => true,
                ) );
                exit;
            }

            $requestedCode = (string) $_POST['download'];
            if ( !i18n_manager_is_valid_lang_code( $requestedCode, $json_languages ) ) {
                echo json_encode( array( 'success' => false, 'result' => false, 'message' => 'Invalid language code' ) );
                exit;
            }

            echo json_encode( i18n_manager_curl_getfile(
                'download',
                i18n_manager_find_json( $json_languages, $requestedCode, 'url' ),
                $requestedCode,
                i18n_manager_find_json( $json_languages, $requestedCode, 'aliases' )
            ) );
            exit;
        }

        if ( isset( $_POST['update-json'] ) ) {
            echo json_encode( i18n_manager_curl_getfile( 'update-json', 'https://github.com/8Mi-Tech/yourls-i18n-manager/raw/main/languages.json' ) );
            exit;
        }

        echo json_encode( array( 'success' => false, 'message' => 'No valid action specified' ) );
        exit;
    }
}

function i18n_manager_generate_form( $name, $lang, $displayName, $nonce, $url = null ) {
    if ( $name === 'download' && ( $url === '' || $url === null ) ) {
        return '';
    }
    return '<form method="post" class="inline-form">'
        . '<input type="hidden" name="nonce" value="' . i18n_manager_esc( $nonce ) . '" />'
        . '<input type="hidden" name="' . i18n_manager_esc( $name ) . '" value="' . i18n_manager_esc( $lang ) . '" />'
        . '<input type="submit" value="' . i18n_manager_esc( $displayName ) . '" class="button" />'
        . '</form>';
}

function i18n_manager_html() {
    $title = i18n_manager_esc( yourls__( 'I18N Manager', 'i18n_manager' ) . ' ' . yourls__( 'Settings', 'i18n_manager' ) );
    $nonce = yourls_create_nonce( 'i18n-manager' );
    $nonceEsc = i18n_manager_esc( $nonce );
    $lang_lc = i18n_manager_esc( yourls__( 'Language Code', 'i18n_manager' ) );
    $lang_ln = i18n_manager_esc( yourls__( 'Language Name', 'i18n_manager' ) );
    $lang_author = i18n_manager_esc( yourls__( 'Authors', 'i18n_manager' ) );
    $lang_ac = i18n_manager_esc( yourls__( 'Action', 'i18n_manager' ) );
    $lang_update_json = i18n_manager_esc( yourls__( 'Update JSON', 'i18n_manager' ) );
    $lang_update_all_lang = i18n_manager_esc( yourls__( 'Update All Language', 'i18n_manager' ) );

    echo <<<HTML
    <style>
    .inline-form { display: inline; margin-right: 4px; }
    #i18n-toast {
        position: fixed;
        top: 20px;
        right: 20px;
        z-index: 9999;
        padding: 10px 16px;
        border-radius: 6px;
        color: #fff;
        font-size: 13px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.2);
        display: none;
    }
    #i18n-toast.ok { background: #16a34a; }
    #i18n-toast.err { background: #dc2626; }
    </style>
    <div id="i18n-toast" role="status" aria-live="polite"></div>
    <script>
    (function() {
        function showToast(msg, ok) {
            var el = document.getElementById('i18n-toast');
            el.textContent = msg;
            el.className = ok ? 'ok' : 'err';
            el.style.display = 'block';
        }
        document.addEventListener('submit', function(e) {
            var form = e.target;
            if (!form.classList || !form.classList.contains('inline-form')) return;
            e.preventDefault();
            var btn = form.querySelector('input[type="submit"]');
            if (btn) btn.disabled = true;
            fetch('plugins.php?page=i18n-manager', {
                method: 'POST',
                body: new URLSearchParams(new FormData(form)),
                credentials: 'same-origin'
            })
            .then(function(r) { return r.json(); })
            .then(function(data) {
                showToast(data.message || (data.success ? 'OK' : 'Error'), !!data.success);
                if (data.refresh) {
                    setTimeout(function() { location.reload(); }, 800);
                }
            })
            .catch(function() {
                showToast('Request failed', false);
            })
            .finally(function() {
                if (btn) btn.disabled = false;
            });
        });
    })();
    </script>
    <h2>{$title}</h2>
    <table class="form-table">
    <tr>
    <th>{$lang_lc}</th>
    <th>{$lang_ln}</th>
    <th>{$lang_author}</th>
    <td>
    {$lang_ac}
    <form method="post" class="inline-form"><input type="hidden" name="nonce" value="{$nonceEsc}" /><input type="hidden" name="update-json" value="true"><input type="submit" value="{$lang_update_json}" class="button" /></form>
    <form method="post" class="inline-form"><input type="hidden" name="nonce" value="{$nonceEsc}" /><input type="hidden" name="download" value="update-all"><input type="submit" value="{$lang_update_all_lang}" class="button" /></form>
    </td>
    </tr>
HTML;

    $languages = i18n_manager_load_languages();
    $languagesDir = __DIR__ . '/../../languages/';
    foreach ( $languages as $language ) {
        $rawCode = isset( $language['code'] ) ? (string) $language['code'] : '';
        if ( preg_match( '/^[a-zA-Z0-9_-]+$/', $rawCode ) !== 1 ) {
            continue;
        }
        $languageCode = i18n_manager_esc( $rawCode );
        $languageName = i18n_manager_esc( isset( $language['nickname'] ) ? $language['nickname'] : '' );
        $languageAuthor = i18n_manager_esc( isset( $language['author'] ) ? $language['author'] : '' );
        $languageRepoURL = i18n_manager_esc( i18n_manager_safe_url( isset( $language['repo-url'] ) ? $language['repo-url'] : '' ) );
        $moFilePath = $languagesDir . $rawCode . '.mo';
        $disableFilePath = $languagesDir . $rawCode . '.disabled';

        echo "<tr><td>{$languageCode}</td><td>{$languageName}</td>"
            . "<td><a target=\"_blank\" rel=\"noopener noreferrer\" href=\"{$languageRepoURL}\">{$languageAuthor}</a></td><td>";

        $langUrl = isset( $language['url'] ) ? $language['url'] : '';
        if ( !file_exists( $moFilePath ) && !file_exists( $disableFilePath ) ) {
            echo i18n_manager_generate_form( 'download', $rawCode, yourls__( 'Download', 'i18n_manager' ), $nonce, $langUrl );
        } else {
            echo i18n_manager_generate_form( 'download', $rawCode, yourls__( 'Update', 'i18n_manager' ), $nonce, $langUrl );
        }

        if ( file_exists( $moFilePath ) ) {
            echo i18n_manager_generate_form( 'disabled', $rawCode, yourls__( 'Disabled', 'i18n_manager' ), $nonce );
        } elseif ( file_exists( $disableFilePath ) ) {
            echo i18n_manager_generate_form( 'enabled', $rawCode, yourls__( 'Enabled', 'i18n_manager' ), $nonce );
        }

        echo '</td></tr>';
    }

    $websiteLang = i18n_manager_esc( yourls_get_locale() );
    $browserLang = i18n_manager_esc( current( explode( ',', isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? $_SERVER['HTTP_ACCEPT_LANGUAGE'] : '' ) ) );
    $lang_tip_browserlang = i18n_manager_esc( yourls__( 'Your Browser language', 'i18n_manager' ) );

    echo <<<HTML
    </table>
    <p>{$lang_tip_browserlang}: {$browserLang}</p>
    <p>website: {$websiteLang}</p>
HTML;
}
