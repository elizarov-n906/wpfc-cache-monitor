<?php
/**
 * Plugin Name: WP Fastest Cache Monitor
 * Plugin URI: https://github.com/elizarov-n906/wpfc-cache-monitor
 * Description: Мониторинг состояния кеша WP Fastest Cache, просмотр файлов и статистика.
 * Version: 2.0
 * Author: Elizarov_n906
 * Author URI: https://github.com/elizarov-n906
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (!defined('ABSPATH')) exit;

class WPFC_Cache_Monitor {
    
    private $cache_dir;
    private const TRANSIENT_KEY = 'wpfc_monitor_data_v2';
    private const CACHE_TTL = 300; // 5 минут
    private const MAX_FILES_TO_SCAN = 2000; // Лимит для производительности
    
    public function __construct() {
        $this->cache_dir = WP_CONTENT_DIR . '/cache/all/';
        
        // Хуки админки
        add_action('admin_menu', [$this, 'add_admin_menu']);
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'add_settings_link']);
        add_action('admin_footer', [$this, 'render_dashboard_widget']);
        
        // Очистка кэша при действиях WPFC
        add_action('wpfc_delete_cache', [$this, 'clear_monitor_cache']);
    }

    /**
     * Добавление пункта меню в "Консоль"
     */
    public function add_admin_menu() {
        add_submenu_page(
            'index.php', // Родительский пункт: Консоль
            'WPFC Cache Monitor',
            'Cache Monitor',
            'manage_options',
            'wpfc-cache-monitor',
            [$this, 'render_settings_page']
        );
    }

    /**
     * Добавление ссылки "Настройки" в список плагинов
     */
    public function add_settings_link($links) {
        $settings_link = '<a href="' . admin_url('index.php?page=wpfc-cache-monitor') . '">Настройки</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    /**
     * Отрисовка страницы настроек
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) return;
        
        // Обработка очистки кэша монитора вручную
        if (isset($_GET['action']) && $_GET['action'] === 'clear_monitor_cache' && isset($_GET['_wpnonce'])) {
            if (wp_verify_nonce($_GET['_wpnonce'], 'clear_monitor_cache')) {
                $this->clear_monitor_cache();
                echo '<div class="notice notice-success is-dismissible"><p>Кэш монитора очищен.</p></div>';
            }
        }

        $data = $this->get_cached_data();
        
        ?>
        <div class="wrap elizarov_n906">
            <style>
                .elizarov_n906 { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif; }
                .elizarov_n906 .custom-container { max-width: 900px; background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); margin-top: 20px; border: 1px solid #c3c4c7; }
                .elizarov_n906 h1 { margin-top: 0; font-size: 23px; font-weight: 600; }
                .elizarov_n906 table { width: 100%; border-collapse: collapse; margin-top: 20px; }
                .elizarov_n906 th, .elizarov_n906 td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
                .elizarov_n906 th { background: #f6f7f7; font-weight: 600; color: #1d2327; }
                .elizarov_n906 .critical { background-color: #ffe6e6 !important; color: #d63638; font-weight: bold; }
                .elizarov_n906 .warning { background-color: #fff8e5 !important; color: #dba617; font-weight: bold; }
                .elizarov_n906 .stats-box { background: #f0f6fc; border: 1px solid #c5d9ed; padding: 15px; border-radius: 4px; margin-top: 20px; }
                .elizarov_n906 .stats-box ul { margin: 10px 0 0 20px; padding: 0; }
                .elizarov_n906 .stats-box li { margin-bottom: 5px; }
                .elizarov_n906 .custom-btn { display: inline-block; padding: 10px 20px; background: #2271b1; color: white !important; text-decoration: none; border-radius: 4px; font-weight: 500; border: none; cursor: pointer; font-size: 14px; margin-top: 20px; transition: background 0.2s; }
                .elizarov_n906 .custom-btn:hover { background: #135e96; }
                .elizarov_n906 .author-footer { margin-top: 40px; color: #666; font-size: 13px; border-top: 1px solid #ddd; padding-top: 10px; }
                .elizarov_n906 .file-list { max-height: 500px; overflow-y: auto; border: 1px solid #eee; }
            </style>

            <h1>WP Fastest Cache Monitor</h1>
            
            <div class="custom-container">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
                    <div class="stats-box">
                        <h3>Статистика кеша</h3>
                        <ul>
                            <li><strong>Всего файлов:</strong> <?php echo number_format($data['total_count']); ?></li>
                            <li><strong>Общий размер:</strong> <?php echo size_format($data['total_size']); ?></li>
                            <li><strong>Последнее обновление:</strong> <?php echo date('d.m.Y H:i:s'); ?></li>
                        </ul>
                    </div>
                    
                    <div class="stats-box" style="background:#fff; border-color:#ddd;">
                        <h3>Управление монитором</h3>
                        <p>Данные кэшируются на <?php echo self::CACHE_TTL; ?> секунд для снижения нагрузки на сервер.</p>
                        <a href="<?php echo wp_nonce_url(admin_url('index.php?page=wpfc-cache-monitor&action=clear_monitor_cache'), 'clear_monitor_cache'); ?>" class="custom-btn">Очистить кэш монитора</a>
                    </div>
                </div>

                <h3>Последние файлы кеша (Top 50)</h3>
                <div class="file-list">
                    <table>
                        <thead>
                            <tr>
                                <th>URL</th>
                                <th>Размер</th>
                                <th>Возраст</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $recent = array_slice($data['files'], 0, 50);
                            if (empty($recent)): ?>
                                <tr><td colspan="3" style="text-align:center;">Файлы не найдены</td></tr>
                            <?php else: 
                                foreach ($recent as $file): 
                                    $age = time() - $file['mtime'];
                            ?>
                                <tr>
                                    <td>
                                        <a href="<?php echo esc_url($file['url']); ?>" target="_blank" rel="noopener noreferrer">
                                            <?php echo esc_html($file['display_path']); ?>
                                        </a>
                                    </td>
                                    <td><?php echo size_format($file['size']); ?></td>
                                    <td><?php echo $this->human_age($age); ?> назад</td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <div class="author-footer">
                    Автор плагина: elizarov_n906
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Виджет в футере админки (на главной консоли)
     */
    public function render_dashboard_widget() {
        // Показываем только на главной странице консоли
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'dashboard') return;
        if (!current_user_can('manage_options')) return;

        $data = $this->get_cached_data();
        
        ?>
        <div id="wpfc-mini-widget" style="margin-top: 20px; padding: 15px; background: #fff; border: 1px solid #c3c4c7; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <h4 style="margin:0 0 10px 0; font-size:14px;">WPFC Cache Status</h4>
            <div style="font-size:13px; color:#50575e;">
                Файлов: <strong><?php echo number_format($data['total_count']); ?></strong> | 
                Размер: <strong><?php echo size_format($data['total_size']); ?></strong>
            </div>
            <div style="margin-top:10px;">
                <a href="<?php echo admin_url('index.php?page=wpfc-cache-monitor'); ?>" style="font-size:12px; color:#2271b1; text-decoration:none;">Подробнее &rarr;</a>
            </div>
        </div>
        <?php
    }

    /**
     * Получение данных с кэшированием
     */
    private function get_cached_data() {
        $data = get_transient(self::TRANSIENT_KEY);
        
        if ($data === false || !is_array($data)) {
            $files = $this->scan_cache_dir($this->cache_dir);
            
            $data = [
                'files' => $files,
                'total_size' => array_sum(array_column($files, 'size')),
                'total_count' => count($files),
            ];
            
            set_transient(self::TRANSIENT_KEY, $data, self::CACHE_TTL);
        }
        
        return $data;
    }

    public function clear_monitor_cache() {
        delete_transient(self::TRANSIENT_KEY);
    }
    
    /**
     * Сканирование директории кеша
     */
    private function scan_cache_dir($dir) {
        $files = [];
        if (!is_dir($dir)) return $files;
        
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::SELF_FIRST
            );
            
            $count = 0;
            
            foreach ($iterator as $file) {
                if ($count++ >= self::MAX_FILES_TO_SCAN) break;

                if ($file->isFile() && $file->getFilename() === 'index.html') {
                    $file_path = $file->getPathname();
                    
                    // Безопасное чтение начала файла
                    $html_sample = @file_get_contents($file_path, false, null, 0, 4096);
                    if ($html_sample === false) continue;
                    
                    $real_url = '';
                    $display_path = '';
                    
                    // Парсинг URL
                    if (preg_match('/<link\s+rel=["\']canonical["\']\s+href=["\'](.*?)["\']/i', $html_sample, $matches)) {
                        $real_url = $matches[1];
                        $parsed = parse_url($real_url);
                        $display_path = isset($parsed['path']) ? $parsed['path'] : '/';
                        if (!empty($parsed['query'])) $display_path .= '?' . $parsed['query'];
                    } elseif (preg_match('/<meta\s+property=["\']og:url["\']\s+content=["\'](.*?)["\']/i', $html_sample, $matches)) {
                        $real_url = $matches[1];
                        $parsed = parse_url($real_url);
                        $display_path = isset($parsed['path']) ? $parsed['path'] : '/';
                    } else {
                        // Fallback
                        $relative_path = str_replace($this->cache_dir, '', $file_path);
                        $relative_path = rtrim($relative_path, '/index.html');
                        $parts = explode('/', trim($relative_path, '/'), 2);
                        $host = $parts[0] ?? '';
                        $path = $parts[1] ?? '';
                        if (!empty($host)) {
                            $real_url = 'https://' . $host . '/' . ltrim($path, '/');
                            $display_path = '/' . ltrim($path, '/');
                        } else {
                            continue;
                        }
                    }
                    
                    if (empty($display_path)) $display_path = '/';
                    
                    $files[] = [
                        'url' => $real_url,
                        'display_path' => $display_path,
                        'size' => $file->getSize(),
                        'mtime' => $file->getMTime(),
                    ];
                }
            }
            
            usort($files, fn($a, $b) => $b['mtime'] - $a['mtime']);
            
        } catch (Exception $e) {
            error_log('WPFC Monitor Error: ' . $e->getMessage());
            return [];
        }
        
        return $files;
    }
    
    private function human_age($seconds) {
        if ($seconds < 60) return $seconds . ' сек';
        if ($seconds < 3600) return floor($seconds / 60) . ' мин';
        if ($seconds < 86400) return floor($seconds / 3600) . ' ч';
        return floor($seconds / 86400) . ' дн';
    }
}

new WPFC_Cache_Monitor();