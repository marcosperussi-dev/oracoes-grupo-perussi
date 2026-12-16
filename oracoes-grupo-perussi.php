<?php
/**
 * Plugin Name:       Orações – Vatican News
 * Plugin URI:        https://grupoperussi.cloud
 * Description:       Exibe as Orações das Horas (Liturgia Horarum, em latim) com áudio, e as demais orações com texto completo, direto do Vatican News em português. Sem banners, sem barra de rádio e sem promoções — só as orações.
 * Version:           1.0.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Grupo Perussi
 * Author URI:        https://grupoperussi.cloud
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       oracoes-grupo-perussi
 * Domain Path:       /languages
 *
 * Fonte dos dados: Vatican News — https://www.vaticannews.va/pt/oracoes.html
 * Horas (áudio): https://www.vaticannews.va/content/vaticannews/la/podcast/liturgia-horarum.podcast.xml
 * As Horas são publicadas 3x por dia (Laudes, Vesperae e Completorium, em latim),
 * não de hora em hora — o feed oficial traz sempre só os 3 áudios mais recentes.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('ORACOES_GP_VERSION', '1.0.2');
define('ORACOES_GP_HORAS_RSS', 'https://www.vaticannews.va/content/vaticannews/la/podcast/liturgia-horarum.podcast.xml');
define('ORACOES_GP_LIST_URL', 'https://www.vaticannews.va/pt/oracoes.html');
define('ORACOES_GP_BASE_URL', 'https://www.vaticannews.va/pt/oracoes');
define('ORACOES_GP_TZ', 'America/Sao_Paulo'); // Brasília, UTC-3

/* ------------------------------------------------------------------ */
/*  Datas — Brasília (UTC-3)                                           */
/* ------------------------------------------------------------------ */

function oracoes_gp_now_brasilia() {
    try {
        return new DateTime('now', new DateTimeZone(ORACOES_GP_TZ));
    } catch (Exception $e) {
        return new DateTime('now');
    }
}

function oracoes_gp_format_datetime_pt($datetime_str) {
    $meses = array(
        1 => 'janeiro', 2 => 'fevereiro', 3 => 'março', 4 => 'abril',
        5 => 'maio', 6 => 'junho', 7 => 'julho', 8 => 'agosto',
        9 => 'setembro', 10 => 'outubro', 11 => 'novembro', 12 => 'dezembro',
    );
    try {
        $dt = new DateTime($datetime_str);
        $dt->setTimezone(new DateTimeZone(ORACOES_GP_TZ));
        return (int) $dt->format('d') . ' de ' . $meses[(int) $dt->format('n')] . ' de ' . $dt->format('Y') . ', ' . $dt->format('H:i') . ' (Brasília)';
    } catch (Exception $e) {
        return $datetime_str;
    }
}

/* ------------------------------------------------------------------ */
/*  Opções                                                             */
/* ------------------------------------------------------------------ */

function oracoes_gp_get_options() {
    $defaults = array(
        'cache_horas_min' => 30,
        'mostrar_horas'   => 1,
        'mostrar_oracoes' => 1,
    );
    $saved = get_option('oracoes_gp_options', array());
    if (!is_array($saved)) {
        $saved = array();
    }
    return wp_parse_args($saved, $defaults);
}

/* ------------------------------------------------------------------ */
/*  Limpeza de HTML                                                    */
/* ------------------------------------------------------------------ */

function oracoes_gp_clean_html($html) {
    $html = (string) $html;
    if (trim($html) === '') {
        return '';
    }
    $html = preg_replace('#<(script|style|audio|iframe)[^>]*>.*?</\1>#is', '', $html);
    $allowed = array(
        'p' => array(), 'br' => array(), 'strong' => array(), 'b' => array(),
        'em' => array(), 'i' => array(), 'u' => array(), 'span' => array(),
        'a' => array('href' => array(), 'target' => array(), 'rel' => array()),
        'ul' => array(), 'ol' => array(), 'li' => array(),
        'blockquote' => array(), 'h2' => array(), 'h3' => array(), 'h4' => array(),
    );
    $html = wp_kses($html, $allowed);
    $html = preg_replace('#<p>\s*(<br\s*/?>)*\s*</p>#i', '', $html);
    return trim($html);
}

/* ------------------------------------------------------------------ */
/*  Orações das Horas — RSS Liturgia Horarum (só os 3 mais recentes)   */
/* ------------------------------------------------------------------ */

function oracoes_gp_get_hours() {
    $options = oracoes_gp_get_options();
    $ttl_min = max(10, (int) $options['cache_horas_min']);
    $key = 'oracoes_gp_horas';

    $cached = get_transient($key);
    if (is_array($cached) && !empty($cached)) {
        return $cached;
    }

    $response = wp_remote_get(ORACOES_GP_HORAS_RSS, array(
        'timeout'    => 15,
        'user-agent' => 'WordPress/Oracoes-Grupo-Perussi',
        'headers'    => array('Accept' => 'application/rss+xml, application/xml, text/xml'),
    ));
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    $body = wp_remote_retrieve_body($response);
    if (!$body) {
        return null;
    }

    libxml_use_internal_errors(true);
    $xml = simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA);
    if (!$xml || !isset($xml->channel->item)) {
        return null;
    }

    $hours = array();
    foreach ($xml->channel->item as $item) {
        $audio = '';
        if (isset($item->enclosure)) {
            $attrs = $item->enclosure->attributes();
            if (isset($attrs['url'])) {
                $audio = (string) $attrs['url'];
            }
        }
        if ($audio === '' && isset($item->guid)) {
            $audio = (string) $item->guid;
        }
        $duration = '';
        $namespaces = $item->getNamespaces(true);
        if (isset($namespaces['itunes'])) {
            $itunes = $item->children($namespaces['itunes']);
            if (isset($itunes->duration)) {
                $duration = (string) $itunes->duration;
            }
        }
        $pub = (string) $item->pubDate;
        $ts = 0;
        if ($pub) {
            try {
                $ts = (new DateTime($pub))->getTimestamp();
            } catch (Exception $e) {
                $ts = 0;
            }
        }
        $hours[] = array(
            'title'    => (string) $item->title,
            'link'     => (string) $item->link,
            'audio'    => $audio,
            'duration' => $duration,
            'pubDate'  => $pub,
            'ts'       => $ts,
        );
    }

    // Mais recente primeiro.
    usort($hours, function ($a, $b) {
        return $b['ts'] <=> $a['ts'];
    });

    if (empty($hours)) {
        return null;
    }
    set_transient($key, $hours, $ttl_min * MINUTE_IN_SECONDS);
    return $hours;
}

/* ------------------------------------------------------------------ */
/*  Demais orações — lista em /pt/oracoes.html                         */
/*  Os slugs são irregulares (ex.: angelus--a-trindades-.html),        */
/*  por isso eles são extraídos dos hrefs da lista, nunca adivinhados.*/
/* ------------------------------------------------------------------ */

function oracoes_gp_fallback_list() {
    $base = ORACOES_GP_BASE_URL . '/';
    return array(
        array('name' => 'À Vossa Proteção', 'url' => $base . 'a-vossa-protecao.html'),
        array('name' => 'Acto de Caridade', 'url' => $base . 'acto-de-caridade.html'),
        array('name' => 'Acto de Contrição', 'url' => $base . 'acto-de-contricao.html'),
        array('name' => 'Alma de Cristo', 'url' => $base . 'alma-de-cristo.html'),
        array('name' => 'Angelus (A Trindades)', 'url' => $base . 'angelus--a-trindades-.html'),
        array('name' => 'Ao Anjo da Guarda', 'url' => $base . 'ao-anjo-da-guarda.html'),
        array('name' => 'Ato de Consagração ao Imaculado Coração de Maria', 'url' => $base . 'ato-de-consagracao-ao-imaculado-coracao-de-maria.html'),
        array('name' => 'Avé Maria', 'url' => $base . 'ave-maria.html'),
        array('name' => 'Benedictus', 'url' => $base . 'benedictus.html'),
        array('name' => 'Comunhão espiritual', 'url' => $base . 'comunhao-espiritual.html'),
        array('name' => 'Credo', 'url' => $base . 'credo.html'),
        array('name' => 'Glória ao Pai', 'url' => $base . 'gloria-ao-pai.html'),
        array('name' => 'Lembrai-vos', 'url' => $base . 'lembrai-vos.html'),
        array('name' => 'Magnificat', 'url' => $base . 'magnificat.html'),
        array('name' => 'Oração à Sagrada Família', 'url' => $base . 'oracao-a-sagrada-familia.html'),
        array('name' => 'Oração a São José', 'url' => $base . 'oracao-a-sao-jose.html'),
        array('name' => 'Pai Nosso', 'url' => $base . 'pai-nosso.html'),
        array('name' => 'Rainha do Céu', 'url' => $base . 'rainha-do-ceu-.html'),
        array('name' => 'Rosário', 'url' => $base . 'rosario.html'),
        array('name' => 'Salve Rainha', 'url' => $base . 'salve-rainha.html'),
        array('name' => 'São Miguel Arcanjo', 'url' => $base . 'sao-miguel-arcanjo.html'),
        array('name' => 'Te Deum', 'url' => $base . 'te-deum.html'),
        array('name' => 'Terço da Divina Misericórdia', 'url' => $base . 'terco-da-divina-misericordia.html'),
        array('name' => 'Vem, Espírito Santo', 'url' => $base . 'vem-espirito-santo.html'),
        array('name' => 'Veni Creator Spiritus', 'url' => $base . 'veni-creator-spiritus.html'),
    );
}

function oracoes_gp_get_list() {
    $key = 'oracoes_gp_lista';
    $cached = get_transient($key);
    if (is_array($cached) && count($cached) >= 10) {
        return $cached;
    }

    $response = wp_remote_get(ORACOES_GP_LIST_URL, array(
        'timeout'    => 15,
        'user-agent' => 'WordPress/Oracoes-Grupo-Perussi',
        'headers'    => array('Accept' => 'text/html'),
    ));
    if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
        $html = wp_remote_retrieve_body($response);
        if ($html && preg_match_all('#<a[^>]+href=["\']([^"\']*?/pt/oracoes/[^"\']+\.html)["\'][^>]*>(.*?)</a>#is', $html, $matches, PREG_SET_ORDER)) {
            $list = array();
            $seen = array();
            foreach ($matches as $m) {
                $url = $m[1];
                if (strpos($url, 'http') !== 0) {
                    $url = 'https://www.vaticannews.va' . $url;
                }
                if (isset($seen[$url])) {
                    continue;
                }
                $name = trim(wp_strip_all_tags($m[2]));
                // Ignora links de navegação/compartilhar sem nome de oração.
                if ($name === '' || strlen($name) < 3 || strlen($name) > 80) {
                    continue;
                }
                if (stripos($name, 'Oração anterior') !== false || stripos($name, 'Oração sucessiva') !== false) {
                    continue;
                }
                $seen[$url] = true;
                $list[] = array('name' => $name, 'url' => $url);
            }
            if (count($list) >= 10) {
                set_transient($key, $list, DAY_IN_SECONDS);
                return $list;
            }
        }
    }

    $fallback = oracoes_gp_fallback_list();
    set_transient($key, $fallback, 6 * HOUR_IN_SECONDS);
    return $fallback;
}

function oracoes_gp_slug_from_url($url) {
    $url = (string) $url;
    $url = preg_replace('/\?.*$/', '', $url);
    $url = rtrim($url, '/');
    $parts = explode('/', $url);
    return end($parts);
}

/* ------------------------------------------------------------------ */
/*  Texto de uma oração — página própria (só texto, sem áudio)         */
/*  Exclui banner de doação, compartilhamento, sidebar e rodapé.       */
/* ------------------------------------------------------------------ */

function oracoes_gp_get_prayer($url) {
    $slug = oracoes_gp_slug_from_url($url);
    // Prefixo v2: invalida o cache da 1.0.0, que trazia textos do rodapé junto.
    $key = 'oracoes_gp_texto2_' . md5($slug);
    $cached = get_transient($key);
    if (is_array($cached) && !empty($cached['text'])) {
        return $cached;
    }

    $response = wp_remote_get($url, array(
        'timeout'    => 15,
        'user-agent' => 'WordPress/Oracoes-Grupo-Perussi',
        'headers'    => array('Accept' => 'text/html'),
    ));
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    $html = wp_remote_retrieve_body($response);
    if (!$html) {
        return null;
    }

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);

    $title = '';
    $h1s = $xpath->query('//h1');
    if ($h1s) {
        foreach ($h1s as $h1) {
            $t = trim($h1->textContent);
            if ($t !== '' && stripos($t, 'Todas as Orações') === false) {
                $title = $t;
                break;
            }
        }
    }

    $text = '';
    $prev_url = '';
    $next_url = '';
    // Só os parágrafos do conteúdo principal (<main> / <article>).
    // Na 1.0.0 o plugin pegava TODOS os <p> da página, incluindo o rodapé
    // ("Atividades do Papa", "A Nossa Fé", "Informações Úteis", etc.).
    $ps = $xpath->query('//main//p | //article//p');
    if (!$ps || $ps->length === 0) {
        $ps = $xpath->query('//p[not(ancestor::footer) and not(ancestor::nav) and not(ancestor::aside)]');
    }
    // Títulos do rodapé/menu que nunca fazem parte da oração.
    $rodape = array(
        'atividades do papa', 'a nossa fé', 'informações úteis', 'outros sites',
        'os nossos canais', 'sua contribuição', 'ajude-nos a levar',
        'copyright', 'dicasterium', 'oração anterior', 'oração sucessiva',
        'outros eventos na programação', 'ouça a transmissão ao vivo',
    );
    if ($ps) {
        foreach ($ps as $p) {
            $t = trim($p->textContent);
            if ($t === '') {
                continue;
            }
            $lower = function_exists('mb_strtolower') ? mb_strtolower($t, 'UTF-8') : strtolower($t);
            $is_rodape = false;
            foreach ($rodape as $bad) {
                if (strpos($lower, $bad) !== false) {
                    $is_rodape = true;
                    break;
                }
            }
            if ($is_rodape) {
                continue;
            }
            if (strlen($t) < 3) {
                continue;
            }
            $text .= '<p>' . esc_html($t) . '</p>';
        }
    }

    // Navegação anterior/sucessiva (ordem alfabética, como na origem).
    $links = $xpath->query('//a');
    if ($links) {
        foreach ($links as $a) {
            $t = trim($a->textContent);
            $href = $a->getAttribute('href');
            if (strpos($href, '/pt/oracoes/') === false) {
                continue;
            }
            if (stripos($t, 'anterior') !== false) {
                $prev_url = (strpos($href, 'http') === 0) ? $href : 'https://www.vaticannews.va' . $href;
            }
            if (stripos($t, 'sucessiva') !== false) {
                $next_url = (strpos($href, 'http') === 0) ? $href : 'https://www.vaticannews.va' . $href;
            }
        }
    }

    if ($text === '') {
        return null;
    }

    $data = array(
        'title'    => $title,
        'url'      => $url,
        'text'     => oracoes_gp_clean_html($text),
        'prev_url' => $prev_url,
        'next_url' => $next_url,
    );
    set_transient($key, $data, DAY_IN_SECONDS);
    return $data;
}

function oracoes_gp_clear_cache() {
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_oracoes_gp_%' OR option_name LIKE '_transient_timeout_oracoes_gp_%' OR option_name LIKE '_transient_oracoes_gp_texto2_%' OR option_name LIKE '_transient_timeout_oracoes_gp_texto2_%'");
}

/* ------------------------------------------------------------------ */
/*  Assets                                                             */
/* ------------------------------------------------------------------ */

function oracoes_gp_enqueue_assets() {
    wp_enqueue_style(
        'oracoes-gp',
        plugins_url('assets/css/style.css', __FILE__),
        array(),
        ORACOES_GP_VERSION
    );
    wp_enqueue_script(
        'oracoes-gp',
        plugins_url('assets/js/script.js', __FILE__),
        array(),
        ORACOES_GP_VERSION,
        true
    );
}

/* ------------------------------------------------------------------ */
/*  Renderização / Shortcode                                           */
/* ------------------------------------------------------------------ */

function oracoes_gp_render($atts = array()) {
    $options = oracoes_gp_get_options();
    $atts = shortcode_atts(array(
        'mostrar_horas'   => $options['mostrar_horas'] ? 'sim' : 'nao',
        'mostrar_oracoes' => $options['mostrar_oracoes'] ? 'sim' : 'nao',
        'oracao'          => '',
        'titulo'          => '', // Sem título por padrão — a página já tem o seu próprio título.
    ), $atts, 'oracoes');

    oracoes_gp_enqueue_assets();
    $list = oracoes_gp_get_list();

    // Oração individual: ?oracao=pai-nosso.html ou ?oracao=<url completa>.
    $requested = '';
    if (isset($_GET['oracao'])) {
        $requested = sanitize_text_field(wp_unslash($_GET['oracao']));
    }
    if ($requested === '' && $atts['oracao'] !== '') {
        $requested = $atts['oracao'];
    }

    ob_start();
    ?>
    <div class="oracoes-gp">
        <?php if (trim($atts['titulo']) !== '') : ?>
            <h2 class="oracoes-gp-title"><?php echo esc_html($atts['titulo']); ?></h2>
        <?php endif; ?>

        <?php if ($requested !== '') : ?>
            <?php
            $url = $requested;
            if (strpos($url, 'http') !== 0) {
                // Aceita slug, nome do arquivo ou nome da oração.
                $found = null;
                foreach ($list as $item) {
                    if (oracoes_gp_slug_from_url($item['url']) === $requested || sanitize_title($item['name']) === sanitize_title($requested)) {
                        $found = $item['url'];
                        break;
                    }
                }
                $url = $found ? $found : ORACOES_GP_BASE_URL . '/' . ltrim($requested, '/');
                if (substr($url, -5) !== '.html') {
                    $url .= '.html';
                }
            }
            $prayer = oracoes_gp_get_prayer($url);
            ?>
            <p><a class="oracoes-gp-btn oracoes-gp-voltar" href="<?php echo esc_url(remove_query_arg('oracao')); ?>">&larr; Todas as orações</a></p>
            <?php if (!$prayer) : ?>
                <div class="oracoes-gp-erro">
                    <p>Não foi possível carregar essa oração no momento.</p>
                    <p><a href="<?php echo esc_url(ORACOES_GP_LIST_URL); ?>" target="_blank" rel="noopener">Ver no Vatican News — Orações</a></p>
                </div>
            <?php else : ?>
                <article class="oracoes-gp-oracao">
                    <h3 class="oracoes-gp-nome"><?php echo esc_html($prayer['title'] !== '' ? $prayer['title'] : $requested); ?></h3>
                    <div class="oracoes-gp-texto"><?php echo $prayer['text']; // já filtrado por wp_kses ?></div>
                    <nav class="oracoes-gp-oracao-nav">
                        <?php if ($prayer['prev_url']) : ?>
                            <a class="oracoes-gp-btn" href="<?php echo esc_url(add_query_arg('oracao', oracoes_gp_slug_from_url($prayer['prev_url']))); ?>">&larr; Oração anterior</a>
                        <?php endif; ?>
                        <?php if ($prayer['next_url']) : ?>
                            <a class="oracoes-gp-btn" href="<?php echo esc_url(add_query_arg('oracao', oracoes_gp_slug_from_url($prayer['next_url']))); ?>">Oração sucessiva &rarr;</a>
                        <?php endif; ?>
                    </nav>
                </article>
            <?php endif; ?>
        <?php else : ?>
            <?php if ($atts['mostrar_horas'] === 'sim') : ?>
                <?php $hours = oracoes_gp_get_hours(); ?>
                <section class="oracoes-gp-horas" aria-label="Orações das Horas">
                    <h3>Orações das Horas</h3>
                    <p class="oracoes-gp-horas-nota">Áudios em latim, publicados pelo Vaticano ao longo do dia (Laudes, Vesperae e Completorium).</p>
                    <?php if (!$hours) : ?>
                        <div class="oracoes-gp-erro"><p>Não foi possível carregar os áudios das Orações das Horas no momento. Tente novamente em alguns minutos.</p></div>
                    <?php else : ?>
                        <?php foreach ($hours as $hour) : ?>
                            <article class="oracoes-gp-hora">
                                <h4><?php echo esc_html($hour['title']); ?><?php if (!empty($hour['duration'])) : ?> <span class="oracoes-gp-duracao">(<?php echo esc_html($hour['duration']); ?>)</span><?php endif; ?></h4>
                                <?php if (!empty($hour['pubDate'])) : ?>
                                    <p class="oracoes-gp-hora-data"><?php echo esc_html(oracoes_gp_format_datetime_pt($hour['pubDate'])); ?></p>
                                <?php endif; ?>
                                <?php if (!empty($hour['audio'])) : ?>
                                    <audio controls preload="none" src="<?php echo esc_url($hour['audio']); ?>">
                                        Seu navegador não suporta o player de áudio.
                                        <a href="<?php echo esc_url($hour['audio']); ?>">Baixar o áudio (MP3)</a>
                                    </audio>
                                    <p class="oracoes-gp-audio-link"><a href="<?php echo esc_url($hour['audio']); ?>" target="_blank" rel="noopener">Baixar o áudio (MP3)</a></p>
                                <?php endif; ?>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <?php if ($atts['mostrar_oracoes'] === 'sim') : ?>
                <section class="oracoes-gp-lista" aria-label="Todas as Orações">
                    <h3>Todas as Orações</h3>
                    <p class="oracoes-gp-filtro">
                        <label for="oracoes-gp-busca">Filtrar as orações</label>
                        <input type="search" id="oracoes-gp-busca" class="oracoes-gp-busca" placeholder="Digite o nome da oração..." autocomplete="off">
                    </p>
                    <ul class="oracoes-gp-grade">
                        <?php foreach ($list as $item) : ?>
                            <li class="oracoes-gp-card" data-nome="<?php echo esc_attr(function_exists('mb_strtolower') ? mb_strtolower($item['name'], 'UTF-8') : strtolower($item['name'])); ?>">
                                <a href="<?php echo esc_url(add_query_arg('oracao', oracoes_gp_slug_from_url($item['url']))); ?>"><?php echo esc_html($item['name']); ?></a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="oracoes-gp-nenhuma" hidden>Nenhuma oração encontrada com esse nome.</p>
                </section>
            <?php endif; ?>
        <?php endif; ?>

        <footer class="oracoes-gp-footer">
            <p>Fonte: <a href="<?php echo esc_url(ORACOES_GP_LIST_URL); ?>" target="_blank" rel="noopener">Vatican News — Orações</a></p>
            <p class="oracoes-gp-credito">Desenvolvido por <a href="https://grupoperussi.cloud" target="_blank" rel="noopener">Grupo Perussi</a> — grupoperussi.cloud</p>
        </footer>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('oracoes', 'oracoes_gp_render');
add_shortcode('oracoes_das_horas', 'oracoes_gp_render');

/* ------------------------------------------------------------------ */
/*  Widget                                                             */
/* ------------------------------------------------------------------ */

class Oracoes_GP_Widget extends WP_Widget {
    public function __construct() {
        parent::__construct(
            'oracoes_gp_widget',
            'Orações — Grupo Perussi',
            array('description' => 'Exibe as Orações das Horas com áudio e a lista de orações do Vatican News.')
        );
    }
    public function widget($args, $instance) {
        echo $args['before_widget'];
        if (!empty($instance['title'])) {
            echo $args['before_title'] . esc_html($instance['title']) . $args['after_title'];
        }
        echo oracoes_gp_render(array('titulo' => ''));
        echo $args['after_widget'];
    }
    public function form($instance) {
        $title = isset($instance['title']) ? $instance['title'] : 'Orações';
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>">Título:</label>
            <input class="widefat" id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                name="<?php echo esc_attr($this->get_field_name('title')); ?>" type="text"
                value="<?php echo esc_attr($title); ?>">
        </p>
        <?php
    }
    public function update($new_instance, $old_instance) {
        $instance = array();
        $instance['title'] = sanitize_text_field($new_instance['title']);
        return $instance;
    }
}
add_action('widgets_init', function () {
    register_widget('Oracoes_GP_Widget');
});

/* ------------------------------------------------------------------ */
/*  Página de configurações                                            */
/* ------------------------------------------------------------------ */

add_action('admin_menu', function () {
    add_options_page(
        'Orações',
        'Orações',
        'manage_options',
        'oracoes-gp',
        'oracoes_gp_settings_page'
    );
});

add_action('admin_init', function () {
    register_setting('oracoes_gp_options', 'oracoes_gp_options', array(
        'sanitize_callback' => function ($input) {
            $out = array();
            $out['cache_horas_min'] = max(10, (int) ($input['cache_horas_min'] ?? 30));
            foreach (array('mostrar_horas', 'mostrar_oracoes') as $k) {
                $out[$k] = !empty($input[$k]) ? 1 : 0;
            }
            return $out;
        },
    ));
});

function oracoes_gp_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    if (isset($_POST['oracoes_gp_limpar_cache']) && check_admin_referer('oracoes_gp_limpar_cache')) {
        oracoes_gp_clear_cache();
        echo '<div class="notice notice-success"><p>Cache das Orações limpo.</p></div>';
    }
    $options = oracoes_gp_get_options();
    ?>
    <div class="wrap">
        <h1>Orações</h1>
        <p>Plugin desenvolvido por <strong><a href="https://grupoperussi.cloud" target="_blank" rel="noopener">Grupo Perussi</a></strong> — grupoperussi.cloud</p>
        <p>Fonte: <a href="https://www.vaticannews.va/pt/oracoes.html" target="_blank" rel="noopener">Vatican News — Orações</a></p>

        <h2>Como usar</h2>
        <p>Crie ou edite uma página e cole o shortcode:</p>
        <p><code>[oracoes]</code></p>
        <p>Para mostrar uma oração direto: <code>[oracoes oracao="pai-nosso.html"]</code></p>
        <p>Para mostrar só as Horas ou só a lista: <code>[oracoes mostrar_oracoes="nao"]</code> ou <code>[oracoes mostrar_horas="nao"]</code></p>
        <p><strong>Importante:</strong> as Orações das Horas são publicadas 3 vezes por dia (Laudes, Vesperae e Completorium, em latim), e o feed oficial traz só os 3 áudios mais recentes — não há uma hora nova a cada hora, nem arquivo de dias anteriores.</p>

        <form method="post" action="options.php">
            <?php settings_fields('oracoes_gp_options'); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="oracoes_gp_cache">Verificar as Horas a cada (minutos)</label></th>
                    <td><input type="number" id="oracoes_gp_cache" name="oracoes_gp_options[cache_horas_min]" value="<?php echo esc_attr($options['cache_horas_min']); ?>" min="10" max="120"> <span class="description">Tempo entre uma verificação e outra do feed das Horas.</span></td>
                </tr>
                <?php foreach (array('mostrar_horas' => 'Mostrar as Orações das Horas', 'mostrar_oracoes' => 'Mostrar a lista de orações') as $k => $label) : ?>
                <tr>
                    <th scope="row"><?php echo esc_html($label); ?></th>
                    <td><input type="checkbox" name="oracoes_gp_options[<?php echo esc_attr($k); ?>]" value="1" <?php checked($options[$k], 1); ?>></td>
                </tr>
                <?php endforeach; ?>
            </table>
            <?php submit_button('Salvar configurações'); ?>
        </form>

        <form method="post">
            <?php wp_nonce_field('oracoes_gp_limpar_cache'); ?>
            <p><button type="submit" name="oracoes_gp_limpar_cache" class="button">Limpar cache agora</button></p>
        </form>
    </div>
    <?php
}

register_deactivation_hook(__FILE__, 'oracoes_gp_clear_cache');
