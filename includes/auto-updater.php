<?php

/**
 * Zhuiyi Auto Updater — 通用 WordPress 插件/主题在线升级模块
 * @author 徐龙
 * @version 2.1.6
 *
 * ── 更新日志 ──
 *
 * 2026-07-01 v2.1.8
 *   - 新增：构造函数支持 description / changelog 参数（推荐方式，不依赖全局函数，彻底解决多插件冲突）
 *   - 修复：get_default_changelog() 新增文件头部 Changelog 字段后备读取
 *
 * 2026-07-01 v2.1.7
 *   - 通用化改造：get_default_description() / get_default_changelog() 改为通用占位内容，
 *     去除原有硬编码的特定插件描述和版本历史
 *   - 版本追踪文档说明：注明常量不可重写，建议各产品保持此文件版本一致
 *
 *  * 2026-07-01 v2.1.6
 *   - tested / requires / requires_php / last_updated 自动读取
 *   - 描述和修订历史支持本地函数读取
 *   - \n 自动转真实换行
 *   - 将“详情弹窗”内容以及“日志开关”放在“检查升级”页面
 * 
 * 2026-06-30 v2.1.1
 *   - 样式(enqueue_admin_assets)不再依赖 menu_parent 参数
 *   - 新增：enqueue_admin_assets 钩子始终注册，外部页面
 *     复用 render_admin_page() 时也能加载自定义样式
 *   - 新增：enqueue_admin_assets 的钩子匹配增加第二个 slug
 *     参数，允许外部菜单 slug（如 zhuiyi-cache-upgrade）
 *     也能命中加载样式
 *
 * 2026-06-30 v2.1.4
 *   - 增强：get_default_description() 改为从插件头部 Description 字段读取
 *   - 增强：get_default_changelog() 改为优先读取本地 inc/changelog.php
 *     远程 JSON 的 description/changelog 变为可选，不再必需
 *   - 文档：远程 JSON 格式调整，description/changelog 标注为可选字段
 *
 * 2026-06-30 v2.1.3
 *   - 新增：get_default_description() / get_default_changelog()
 *     当远程 JSON 未提供 description 或 changelog 时，
 *     plugin_api_info() 自动降级使用内置默认内容
 *   - 优化：plugin_api_info() slug 匹配同时支持短名称和完整 basename
 *
 * 2026-06-30 v2.1.2
 *   - 增强：plugin_api_info() 的 sections（description/changelog）
 *     改为从远程 JSON 读取，自托管插件也能显示丰富的
 *     「查看详情」弹窗内容
 *   - 文档：远程 JSON 格式增加 description、changelog 字段说明
 *
 *
 * 本文件直接放入你的主题或插件项目中，每个产品各自捆绑一份。
 * 自带 class_exists 保护 + 版本追踪，多个产品在同一个站点共存时不会冲突。
 * 谁先加载谁生效，无需安装任何独立插件。
 *
 * 已整合：插件列表"查看详情"链接（plugin_row_meta）、版本历史解析
 * （zhuiyi_parse_changelog）、升级横幅（zhuiyi_format_upgrade_banner）、
 * 后台"检查更新"页面、远程版本检测等功能全部集成于此单个文件中。
 *
 * ── 在主题 functions.php 中 ──
 *
 *    // 先加载本文件（如果尚未被其他产品加载）
 *    if (!class_exists('Zhuiyi_Auto_Updater')) {
 *        require_once get_template_directory() . '/inc/auto-updater.php';
 *    }
 *    // 然后启用
 *    if (class_exists('Zhuiyi_Auto_Updater')) {
 *        new Zhuiyi_Auto_Updater([
 *            'plugin_file' => get_template_directory() . '/style.css',
 *            'menu_parent' => 'themes.php',
 *            'menu_title'  => '检查更新',
 *        ]);
 *    }
 *
 * ── 在插件主文件中 ──
 *
 *    if (!class_exists('Zhuiyi_Auto_Updater')) {
 *        require_once plugin_dir_path(__FILE__) . 'inc/auto-updater.php';
 *    }
 *    if (class_exists('Zhuiyi_Auto_Updater')) {
 *        new Zhuiyi_Auto_Updater([
 *            'plugin_file' => __FILE__,
 *            'menu_parent' => 'plugins.php',
 *            'menu_title'  => '检查更新',
 *        ]);
 *    }
 *
 * 功能：
 *  - 自动检测远程版本，注入 WordPress 更新系统（插件 + 主题双模式）
 *  - 24 小时缓存远程数据，避免拖慢后台
 *  - 更新完成后自动清理缓存，防止陈旧的升级提示
 *  - 自动识别运行环境（插件/主题），无需手动指定 type
 *  - 后台「查看版本详情」弹窗完美支持（plugins_api + themes_api）
 *  - 自带后台「检查更新」子菜单页面（可选，不依赖任何前端框架）
 *  - plugin_slug / current_version / update_url / text_domain / plugin_name
 *    以及 tested / requires / requires_php / last_updated 均自动从文件头部读取
 *  - 描述：优先从文件头部 Detail Description 字段读取（HTML），回退到标准 Description 字段
 *  - 更新日志：优先从文件头部 Version History 字段读取（HTML），回退到标准 Changelog 字段
 *  - 也支持构造函数参数直接传入（description / changelog），适合动态内容
 *  - 修订历史中的 \n 自动转为真实换行显示
 *  - 多实例共存 — 一个站点可同时管理多个插件和主题的更新
 *
 */

/*
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  用法一：插件（复制以下代码到插件主文件）                     ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * 插件主文件头部需包含以下字段（供 get_file_data 读取）：
 *
 * 
Plugin Name:       My Plugin
Plugin URI:        https://example.com/
Description:       A WordPress Plugin.
Version:           1.0.0
Author:            Author Name
Author URI:        https://example.com/
License:           GPL v2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html
Text Domain:       my-plugin
Domain Path:       /languages
Requires at least: 6.0
Tested up to:      6.7
Requires PHP:      7.4
Update URI:        https://update.xu-long.com/plugins/my-plugin.json
Last Updated:      2026-07-01           ← 可选，弹窗"最近更新"显示
Changelog:         v1.1.0\n- 更新内容   ← 可选，弹窗"修订历史"显示（仅最新版本）
Detail Description: <p>插件介绍</p>\n<h3>核心特性</h3>  ← 可选，弹窗"描述"显示完整 HTML
Version History:   <h4>v1.1.0 - 2026-07-01</h4>\n<ul>  ← 可选，弹窗/升级页显示全部版本历史 HTML
 *
 * --- 以下为引用代码（直接复制使用）---
 *
// 加载内置升级模块（自带 class_exists 保护，多产品共存时不会冲突）
if (!class_exists('Zhuiyi_Auto_Updater')) {
    require_once plugin_dir_path(__FILE__) . 'inc/auto-updater.php';
}

// 下面这段代码是为了增加升级检查菜单，非必须添加，可以不添加
if (class_exists('Zhuiyi_Auto_Updater')) {
    new Zhuiyi_Auto_Updater([
        'plugin_file'     => __FILE__,               // 插件主文件路径
        'menu_parent'     => 'plugins.php',          // 可选，留空则无后台菜单（更新检测仍有效）
        'menu_title'      => '检查更新',              // 可选
    ]);
}



/*
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  用法二：主题（复制以下代码到 functions.php）                 ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * style.css 头部需包含以下字段（供 get_file_data 读取）：
 *
Theme Name: My Theme
Theme URI: https://example.com/
Author: Author Name
Author URI: https://example.com/
Description: A lightweight responsive WordPress theme.
Version: 1.0.0
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 8.0
Update URI: https://update.xu-long.com/themes/my-theme.json
Text Domain: my-theme
Domain Path: /languages
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Last Updated:      2026-07-01           ← 可选
Changelog:         v1.0.0\n- 初始版本   ← 可选
Detail Description: <p>主题介绍</p>\n<h3>功能特性</h3>  ← 可选
Version History:   <h4>v1.0.0</h4>\n<ul>  ← 可选
 *
 * --- 以下为引用代码（直接复制使用）---
 *
// 加载内置升级模块（自带 class_exists 保护，多产品共存时不会冲突）
if (!class_exists('Zhuiyi_Auto_Updater')) {
    require_once get_template_directory() . '/inc/auto-updater.php';
}
    
// 下面这段代码是为了增加升级检查菜单，非必须添加，可以不添加
if (class_exists('Zhuiyi_Auto_Updater')) {
    new Zhuiyi_Auto_Updater([
        'plugin_file'     => get_template_directory() . '/style.css',
        'menu_parent'     => 'themes.php',           // 可选
        'menu_title'      => '检查更新',              // 可选
    ]);
}

/*
 * ╔══════════════════════════════════════════════════════════════╗
 * ║  远程 JSON 格式（仅 version 和 download_url 为必需）         ║
 * ╚══════════════════════════════════════════════════════════════╝
 *
 * 插件：
{
    "slug":         "my-plugin",
    "name":         "My Plugin",
    "version":      "1.1.0",
    "author":       "Author Name",
    "download_url": "https://update.xu-long.com/download.php?asset=plugins/my-plugin/my-plugin-1.1.0.zip",
    "requires":     "6.0",
    "requires_php": "7.4",
    "tested":       "6.7",
    "last_updated": "2026-06-30",
    "sections": {
        "description": "插件介绍文本（弹窗描述页显示）",
        "changelog":  "v1.1.0\n- 更新内容（弹窗修订历史+升级横幅显示）"
    },
    "plugin":       "my-plugin/my-plugin.php"
}
 *
 * 主题：
{
    "slug":         "my-theme",
    "name":         "My Theme",
    "version":      "1.1.0",
    "author":       "Author Name",
    "download_url": "https://update.xu-long.com/download.php?asset=themes/my-theme/my-theme-1.1.0.zip",
    "requires":     "6.0",
    "requires_php": "8.0",
    "tested":       "6.7",
    "last_updated": "2026-06-30",
    "sections": {
        "description": "主题介绍文本",
        "changelog":  "v1.1.0\n- 初始版本"
    }
}
 */

if (!defined('ABSPATH')) {
    exit;
}

/*
 * ╔══════════════════════════════════════════════════════════════════╗
 * ║  版本追踪                                                     ║
 * ╚══════════════════════════════════════════════════════════════════╝
 *
 * 当多个插件/主题各自捆绑此文件时，首个被加载的版本生效（其类定义被使用）。
 * ZHUIYI_AUTO_UPDATER_VERSION 常量记录最先加载的版本号
 * （PHP 常量一旦定义不可重写）。
 *
 * ⚠ 建议：在所有产品中保持此文件版本一致，以确保获得最新功能与修复。
 *   如果某个产品长期未更新此文件，而另一个新产品更新了它，
 *   则谁先被 WordPress 加载谁生效（插件按字母序，主题按启用顺序）。
 */
if (!defined('ZHUIYI_AUTO_UPDATER_VERSION')) {
    // 当前文件版本 — 修改此文件时同步更新这里的数字
    define('ZHUIYI_AUTO_UPDATER_VERSION', '2.1.6');
}
// 注：PHP 常量一旦定义不可重写。如果某产品加载了更旧版本的此模块，
// 常量仍保留旧值。建议在所有产品中保持此文件版本一致。

if (!class_exists('Zhuiyi_Auto_Updater')) {
class Zhuiyi_Auto_Updater
{
    /**
     * 调试开关：设为 true 时在后台顶部输出状态信息
     * 生产环境请保持 false
     */
    public const DEBUG = false;

    /**
     * 全局实例池（按 plugin_slug 索引，支持插件和主题同时存在多个实例）
     * @var array<string, self>
     */
    private static $instances = [];

    /** @var string 类型：plugin 或 theme（自动识别） */
    private $type;
    /** @var string 插件/主题主文件路径 */
    private $plugin_file;
    /** @var string slug */
    private $plugin_slug;
    /** @var string 远程版本信息 JSON 地址 */
    private $update_url;
    /** @var string 当前版本 */
    private $current_version;
    /** @var string 文本域（用于 i18n） */
    private $text_domain;
    /** @var string 最高测试 WordPress 版本 */
    private $tested_wp;
    /** @var string 最低 WordPress 版本 */
    private $requires_wp;
    /** @var string 最低 PHP 版本 */
    private $requires_php;
    /** @var string 最后更新时间（来自文件头部 Last Updated） */
    private $last_updated;

    /** @var string 插件主页（从文件头部 Plugin URI 读取） */
    private $plugin_uri = '';

    /** @var int 远程数据获取超时（秒） */
    private $http_timeout;

    /* ---- 后台页面相关 ---- */
    /** @var string 父菜单 slug（空 = 不注册菜单） */
    private $menu_parent;
    /** @var string 子菜单 slug */
    private $menu_slug;
    /** @var string 菜单标题 */
    private $menu_title;
    /** @var string 显示名称 */
    private $plugin_name;

    /** @var string 缓存键名前缀 */
    private $cache_prefix;

    /** @var string 自定义描述 HTML（构造函数传入，优先级最高） */
    private $description = '';
    /** @var string 自定义更新日志 HTML（构造函数传入，优先级最高） */
    private $changelog = '';

    /**
     * 构造函数
     *
     * 支持的参数：
     *  - plugin_file       (string) 主文件路径（必需）
     *  - menu_parent       (string) 后台父菜单 slug（空=不注册菜单）
     *  - menu_title        (string) 菜单标题，默认"检查更新"
     *  - plugin_slug       (string) slug，默认自动推导
     *  - update_url        (string) 远程版本信息 URL，默认从头部 Update URI 读取
     *  - current_version   (string) 当前版本号，默认从头部 Version 读取
     *  - text_domain       (string) 文本域，默认从文件头部自动检测
     *  - plugin_name       (string) 显示名称，默认从头部 Plugin/Theme Name 读取
     *  - tested_wp         (string) 最高测试 WP 版本
     *  - requires_wp       (string) 最低 WP 版本
     *  - requires_php      (string) 最低 PHP 版本
     *  - http_timeout      (int)    远程请求超时秒数，默认 5
     *  - description       (string) 描述 HTML（★ 传入后不依赖全局函数）
     *  - changelog         (string) 更新日志 HTML（★ 传入后不依赖全局函数）
     *
     * @param array $args 配置参数
     */
    public function __construct(array $args = [])
    {
        $this->plugin_file       = $args['plugin_file']       ?? '';
        $this->update_url        = $args['update_url']        ?? '';
        $this->current_version   = $args['current_version']   ?? '';
        $this->text_domain       = $args['text_domain']       ?? '';
        $this->tested_wp         = $args['tested_wp']         ?? '';
        $this->requires_wp       = $args['requires_wp']       ?? '';
        $this->requires_php      = $args['requires_php']      ?? '';
        $this->http_timeout      = $args['http_timeout']      ?? 5;
        $this->menu_parent       = $args['menu_parent']       ?? '';
        $this->menu_title        = $args['menu_title']        ?? '检查更新';
        $this->plugin_name       = $args['plugin_name']       ?? '';
        $this->description       = $args['description']       ?? '';
        $this->changelog         = $args['changelog']         ?? '';
        $this->plugin_uri        = $args['plugin_uri']        ?? '';

        // 自动识别类型（插件 / 主题）
        $this->type = $this->detect_type();

        // slug 自动推导（如果未手动指定）
        $this->plugin_slug = $args['plugin_slug'] ?? $this->detect_slug();

        // 版本号自动推导（如果未手动指定）
        if (empty($this->current_version) && !empty($this->plugin_file)) {
            $this->current_version = $this->detect_version();
        }

        // update_url 自动推导（如果未手动指定，从文件头部 Update URI 读取）
        if (empty($this->update_url) && !empty($this->plugin_file)) {
            $this->update_url = $this->detect_update_url();
        }

        // text_domain 自动推导（如果未手动指定）
        if (empty($this->text_domain) && !empty($this->plugin_file)) {
            $this->text_domain = $this->detect_text_domain();
        }

        // plugin_name 自动推导（如果未手动指定，用作后台显示名称）
        if (empty($this->plugin_name) && !empty($this->plugin_file)) {
            $this->plugin_name = $this->detect_name();
        }

        // tested/requires/requires_php 自动从文件头部读取
        if (empty($this->tested_wp) && !empty($this->plugin_file)) {
            $this->tested_wp = $this->detect_header_field('Tested up to');
        }
        if (empty($this->requires_wp) && !empty($this->plugin_file)) {
            $this->requires_wp = $this->detect_header_field('Requires at least');
        }
        if (empty($this->requires_php) && !empty($this->plugin_file)) {
            $this->requires_php = $this->detect_header_field('Requires PHP');
        }
        // last_updated 自动从文件头部读取
        if (empty($this->last_updated) && !empty($this->plugin_file)) {
            $this->last_updated = $this->detect_header_field('Last Updated');
        }
        // plugin_uri 自动从文件头部 Plugin URI 读取
        if (empty($this->plugin_uri) && !empty($this->plugin_file)) {
            if ($this->type === 'theme') {
                $theme = wp_get_theme(basename(dirname($this->plugin_file)));
                if ($theme->exists()) {
                    $uri = $theme->get('ThemeURI');
                    $this->plugin_uri = !empty($uri) && $uri !== 'false' ? $uri : '';
                }
            } elseif (function_exists('get_file_data')) {
                $header = get_file_data($this->plugin_file, ['plugin_uri' => 'Plugin URI']);
                $this->plugin_uri = $header['plugin_uri'] ?? '';
            }
        }
        // 兜底默认值
        if (empty($this->tested_wp))    $this->tested_wp    = '6.7';
        if (empty($this->requires_wp))  $this->requires_wp  = '6.0';
        if (empty($this->requires_php)) $this->requires_php = '7.4';

        $this->cache_prefix = 'wpu_' . $this->plugin_slug;
        $this->menu_slug    = $this->plugin_slug . '_update_check';

        // 存入实例池（按 slug 索引，支持插件和主题同时存在多个实例）
        self::$instances[$this->plugin_slug] = $this;

        // 只要提供了主文件路径就注册钩子
        // update_url 即使为空也不影响菜单显示；更新检查相关方法内部会自行处理
        if (!empty($this->plugin_file)) {
            $this->register_hooks();
        }
    }

    /**
     * 获取全局实例
     *
     * @param string|null $slug 指定 slug 则返回对应实例，否则返回第一个实例
     * @return self|null
     */
    public static function get_instance($slug = null)
    {
        if ($slug !== null) {
            return self::$instances[$slug] ?? null;
        }
        return !empty(self::$instances) ? reset(self::$instances) : null;
    }

    /**
     * 魔术方法：允许外部读取关键属性的值（只读）
     *
     * @param string $name
     * @return mixed|null
     */
    public function __get($name)
    {
        $readable = ['plugin_slug', 'update_url', 'current_version', 'plugin_name',
                      'text_domain', 'type', 'plugin_file', 'menu_slug',
                      'last_updated', 'tested_wp', 'requires_wp', 'requires_php',
                      'plugin_uri'];
        if (in_array($name, $readable, true)) {
            return $this->$name;
        }
        return null;
    }

    /* ======================================================================
     * 环境检测
     * ====================================================================== */

    /**
     * 根据文件路径自动识别当前是插件还是主题
     *
     * @return string 'plugin' 或 'theme'
     */
    private function detect_type()
    {
        if (empty($this->plugin_file)) {
            return 'plugin';
        }

        $file = $this->normalize_path($this->plugin_file);

        // 检查是否在插件目录
        if (defined('WP_PLUGIN_DIR')) {
            $plugin_dir = $this->normalize_path(WP_PLUGIN_DIR);
            if ($plugin_dir && strpos($file, $plugin_dir) === 0) {
                return 'plugin';
            }
        }

        // 检查是否在 MU 插件目录
        if (defined('WPMU_PLUGIN_DIR')) {
            $mu_dir = $this->normalize_path(WPMU_PLUGIN_DIR);
            if ($mu_dir && strpos($file, $mu_dir) === 0) {
                return 'plugin';
            }
        }

        // 检查是否在主题目录
        if (function_exists('get_theme_root')) {
            $theme_root = $this->normalize_path(get_theme_root());
            if ($theme_root && strpos($file, $theme_root) === 0) {
                return 'theme';
            }
        }

        return 'plugin';
    }

    /**
     * 统一路径分隔符，确保 Windows / Linux 路径比较一致
     *
     * @param  string $path
     * @return string
     */
    private function normalize_path($path)
    {
        return str_replace('\\', '/', $path);
    }

    /**
     * 自动推导 slug（目录名）
     *
     * 插件：从 plugin_file 所在目录名推导（如 my-plugin/my-plugin.php → my-plugin）
     * 主题：从 plugin_file 所在主题目录名推导（如 themes/peek-medica/style.css → peek-medica）
     *
     * @return string
     */
    private function detect_slug()
    {
        if (empty($this->plugin_file)) {
            return '';
        }

        if ($this->type === 'theme') {
            // 主题：plugin_file = .../themes/peek-medica/style.css → peek-medica
            return basename(dirname($this->plugin_file));
        }

        // 插件：plugin_file = .../plugins/my-plugin/my-plugin.php → my-plugin
        $basename = plugin_basename($this->plugin_file);
        $slug = dirname($basename);
        return $slug === '.' ? basename($basename, '.php') : $slug;
    }

    /**
     * 自动从文件头部读取版本号
     *
     * 插件：读取 PHP 文件头部的 Version 字段
     * 主题：读取 style.css 头部的 Version 字段
     *
     * @return string
     */
    private function detect_version()
    {
        // 主题：从 style.css 读取
        if ($this->type === 'theme') {
            $theme = wp_get_theme(basename(dirname($this->plugin_file)));
            if ($theme->exists()) {
                return $theme->get('Version') ?: '';
            }
        }

        // 插件：从 PHP 主文件头部读取
        if ($this->type === 'plugin' && function_exists('get_file_data')) {
            $header = get_file_data($this->plugin_file, ['version' => 'Version']);
            return $header['version'] ?? '';
        }

        return '';
    }

    /**
     * 自动从文件头部读取 Update URI 作为 update_url
     *
     * 插件：读取 PHP 主文件头部的 Update URI 字段
     * 主题：读取 style.css 头部的 Update URI 字段
     *
     * 这样只需在文件头部维护一处 URL，无需在 PHP 配置中重复。
     *
     * @return string
     */
    private function detect_update_url()
    {
        if ($this->type === 'theme') {
            $theme = wp_get_theme(basename(dirname($this->plugin_file)));
            if ($theme->exists()) {
                $uri = $theme->get('UpdateURI');
                if (!empty($uri) && $uri !== 'false') {
                    return $uri;
                }
            }
        }

        // 插件：从 PHP 主文件头部读取
        if ($this->type === 'plugin' && function_exists('get_file_data')) {
            $header = get_file_data($this->plugin_file, ['update_uri' => 'Update URI']);
            $uri = $header['update_uri'] ?? '';
            if (!empty($uri) && $uri !== 'false') {
                return $uri;
            }
        }

        return '';
    }

    /**
     * 自动从文件头部读取 Text Domain
     *
     * 插件：读取 PHP 主文件头部的 Text Domain 字段
     * 主题：读取 style.css 头部的 Text Domain 字段
     *
     * @return string
     */
    private function detect_text_domain()
    {
        if ($this->type === 'theme') {
            $theme = wp_get_theme(basename(dirname($this->plugin_file)));
            if ($theme->exists()) {
                $domain = $theme->get('TextDomain');
                if (!empty($domain)) {
                    return $domain;
                }
            }
        }

        if ($this->type === 'plugin' && function_exists('get_file_data')) {
            $header = get_file_data($this->plugin_file, ['text_domain' => 'Text Domain']);
            $domain = $header['text_domain'] ?? '';
            if (!empty($domain)) {
                return $domain;
            }
        }

        return '';
    }

    /**
     * 自动从文件头部读取显示名称
     *
     * 插件：读取 PHP 主文件头部的 Plugin Name 字段
     * 主题：读取 style.css 头部的 Theme Name 字段
     *
     * @return string
     */
    private function detect_name()
    {
        if ($this->type === 'theme') {
            $theme = wp_get_theme(basename(dirname($this->plugin_file)));
            if ($theme->exists()) {
                $name = $theme->get('Name');
                if (!empty($name)) {
                    return $name;
                }
            }
        }

        if ($this->type === 'plugin' && function_exists('get_file_data')) {
            $header = get_file_data($this->plugin_file, ['name' => 'Plugin Name']);
            $name = $header['name'] ?? '';
            if (!empty($name)) {
                return $name;
            }
        }

        return '';
    }

    /**
     * 从文件头部读取任意字段值（如 Tested up to、Requires at least 等）
     *
     * 插件：读取 PHP 主文件头部；主题：读取 style.css 头部
     *
     * @param  string $field 字段名（如 'Tested up to'）
     * @return string
     */
    private function detect_header_field($field)
    {
        $key = sanitize_key($field);

        if ($this->type === 'theme') {
            $theme = wp_get_theme(basename(dirname($this->plugin_file)));
            if ($theme->exists()) {
                $value = $theme->get($field);
                if (!empty($value) && $value !== 'false') {
                    return $value;
                }
            }
        }

        if (function_exists('get_file_data')) {
            $header = get_file_data($this->plugin_file, [$key => $field]);
            $value  = $header[$key] ?? '';
            if (!empty($value) && $value !== 'false') {
                return $value;
            }
        }

        return '';
    }

    /**
     * 获取该项在 transient 中使用的键名
     *
     * @return string
     */
    private function get_transient_key()
    {
        if ($this->type === 'theme') {
            return $this->plugin_slug;
        }
        return plugin_basename($this->plugin_file);
    }

    /**
     * 翻译辅助：设置 text_domain 时走 i18n，否则直接返回原文
     *
     * @param  string $text
     * @return string
     */
    private function t($text)
    {
        if ($this->text_domain) {
            return __($text, $this->text_domain);
        }
        return $text;
    }

    /* ======================================================================
     * 钩子注册
     * ====================================================================== */

    private function register_hooks()
    {
        // 注入更新信息到 WordPress 更新检测结果
        if ($this->type === 'theme') {
            add_filter('pre_set_site_transient_update_themes', [$this, 'check_for_updates']);
        } else {
            add_filter('pre_set_site_transient_update_plugins', [$this, 'check_for_updates']);
        }

        // 提供更新详情弹窗信息（插件用 plugins_api，主题用 themes_api）
        if ($this->type === 'theme') {
            add_filter('themes_api', [$this, 'theme_api_info'], 10, 3);
        } else {
            add_filter('plugins_api', [$this, 'plugin_api_info'], 10, 3);
        }

        // 激活 / 切换时清理缓存
        add_action('activated_plugin', [$this, 'clear_update_cache']);
        add_action('switch_theme', [$this, 'clear_update_cache']);

        // 更新完成后彻底清理缓存
        add_action('upgrader_process_complete', [$this, 'after_update'], 10, 2);

        // 注册后台「检查更新」子菜单
        if (!empty($this->menu_parent)) {
            add_action('admin_menu', [$this, 'register_admin_page']);
        }

        // 插件列表"查看详情"链接（主题不适用）
        if ($this->type === 'plugin') {
            add_filter('plugin_row_meta', [$this, 'add_view_details_link'], 10, 2);
        }

        // 样式：无论 menu_parent 是否设置，外部页面复用 render_admin_page() 时也需要样式
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_assets']);

        // 调试：DEBUG 为 true 时在后台顶部显示状态
        if (self::DEBUG) {
            add_action('admin_notices', [$this, 'debug_notice']);
        }
    }

    /* ======================================================================
     * 更新检查核心逻辑
     * ====================================================================== */

    /**
     * 检查并注入更新信息到 WordPress update transient
     *
     * @param object $transient
     * @return object
     */
    public function check_for_updates($transient)
    {
        if (empty($transient->checked)) {
            return $transient;
        }

        $key = $this->get_transient_key();

        // 始终先清理残留的陈旧的记录（OPcache 可能导致常量返回旧版本号）
        unset($transient->response[$key]);

        // 优先用 WordPress 检测到的版本（不受 OPcache 影响）
        $current_version = $transient->checked[$key] ?? $this->current_version;

        $update_data = $this->get_update_data();

        if ($update_data && version_compare($current_version, $update_data['version'], '<')) {
            $this->inject_update($transient, $key, $update_data);
        }

        return $transient;
    }

    /**
     * 将更新信息注入 transient（插件与主题的格式不同）
     *
     * @param object $transient
     * @param string $key
     * @param array  $update_data
     */
    private function inject_update(&$transient, $key, $update_data)
    {
        $url = isset($update_data['url']) ? $update_data['url'] : $this->get_project_url();

        if ($this->type === 'theme') {
            // 主题 transient 使用数组格式
            $transient->response[$key] = [
                'theme'         => $key,
                'new_version'   => $update_data['version'],
                'url'           => $url,
                'package'       => $update_data['download_url'],
                'requires'      => $update_data['requires'] ?? $this->requires_wp,
                'requires_php'  => $update_data['requires_php'] ?? $this->requires_php,
                'tested'        => $update_data['tested'] ?? $this->tested_wp,
            ];
        } else {
            // 插件 transient 使用对象格式
            $transient->response[$key] = (object) [
                'id'            => $key,
                'slug'          => $this->plugin_slug,
                'plugin'        => $key,
                'new_version'   => $update_data['version'],
                'url'           => $url,
                'package'       => $update_data['download_url'],
                'tested'        => $update_data['tested'] ?? $this->tested_wp,
                'requires'      => $update_data['requires'] ?? $this->requires_wp,
                'requires_php'  => $update_data['requires_php'] ?? $this->requires_php,
                'sections'      => [],
                'compatibility' => [],
            ];
        }
    }

    /**
     * 从远程服务器获取更新信息
     *
     * @return array|false
     */
    private function fetch_remote_data()
    {
        $response = wp_remote_get($this->update_url, [
            'timeout'    => $this->http_timeout,
            'user-agent' => 'WordPress/' . get_bloginfo('version') . '; ' . get_bloginfo('url'),
        ]);

        if (is_wp_error($response)) {
            return false;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (is_array($data) && isset($data['version'], $data['download_url'])) {
            return $data;
        }

        return false;
    }

    /**
     * 获取缓存的更新数据，不存在时自动从远程获取
     *
     * @return array|false
     */
    public function get_update_data()
    {
        $cache_key   = $this->cache_prefix . '_update_data';
        $update_data = get_transient($cache_key);

        if (false === $update_data) {
            error_log('[Zhuiyi Cache Purge] 远程 JSON: 缓存未命中，重新拉取 ' . $this->update_url);
            $update_data = $this->fetch_remote_data();
            if ($update_data) {
                set_transient($cache_key, $update_data, DAY_IN_SECONDS);
                error_log('[Zhuiyi Cache Purge] 远程 JSON: 拉取成功，字段: ' . implode(', ', array_keys($update_data)));
            } else {
                error_log('[Zhuiyi Cache Purge] 远程 JSON: 拉取失败');
            }
        } else {
            error_log('[Zhuiyi Cache Purge] 远程 JSON: 命中缓存，字段: ' . implode(', ', array_keys($update_data)));
        }

        return $update_data;
    }

    /**
     * 获取项目详情页 URL
     * 基于 update_url 所在目录推测
     *
     * @return string
     */
    private function get_project_url()
    {
        // 优先从插件头部 Plugin URI 读取（如 https://xu-long.com/）
        if (!empty($this->plugin_uri)) {
            return trailingslashit($this->plugin_uri);
        }
        // 后备：从 update_url 所在目录推导
        $dir = dirname($this->update_url);
        return trailingslashit($dir . '/' . $this->plugin_slug);
    }

    /**
     * 获取默认插件描述（远程 JSON 未提供 description 时代替）
     *
     * @return string HTML
     */
        public function get_default_description()
    {
        // 优先级 1：构造函数传入的 description 参数
        if (!empty($this->description)) {
            return $this->description;
        }

        // 优先级 2：文件头部 Detail Description 字段（HTML 描述，自定义字段）
        $homepage = $this->get_project_url();
        if (!empty($this->plugin_file) && function_exists('get_file_data')) {
            // 先尝试 Detail Description（自定义 HTML 字段）
            $header = get_file_data($this->plugin_file, ['detail_desc' => 'Detail Description']);
            $raw = $header['detail_desc'] ?? '';
            if (!empty($raw)) {
                return str_replace('\\n', "\n", $raw)
                     . ($homepage ? '<p><a href="' . esc_url($homepage) . '" target="_blank">' . esc_html($this->t('访问主页 →')) . '</a></p>' : '');
            }
            // 后备：标准 Description 字段（纯文本）
            $header2 = get_file_data($this->plugin_file, ['description' => 'Description']);
            $raw2 = $header2['description'] ?? '';
            if (!empty($raw2)) {
                return '<p>' . esc_html($raw2) . '</p>'
                     . ($homepage ? '<p><a href="' . esc_url($homepage) . '" target="_blank">' . esc_html($this->t('访问主页 →')) . '</a></p>' : '');
            }
        }

        return '<p>' . esc_html($this->t('暂无详细描述。')) . '</p>'
             . ($homepage ? '<p><a href="' . esc_url($homepage) . '" target="_blank">' . esc_html($this->t('访问主页 →')) . '</a></p>' : '');
    }

    public function get_default_changelog()
    {
        // 优先级 1：构造函数传入的 changelog 参数
        if (!empty($this->changelog)) {
            return $this->changelog;
        }

        // 优先级 2：文件头部 Version History 字段（HTML，自定义字段）
        if (!empty($this->plugin_file) && function_exists('get_file_data')) {
            // 先尝试 Version History（完整版本历史 HTML 字段）
            $header = get_file_data($this->plugin_file, ['version_history' => 'Version History']);
            $raw = $header['version_history'] ?? '';
            if (!empty($raw)) {
                return str_replace('\\n', "\n", $raw);
            }
            // 后备：标准 Changelog 字段（当前版本简讯）
            $header2 = get_file_data($this->plugin_file, ['changelog' => 'Changelog']);
            $raw2 = $header2['changelog'] ?? '';
            if (!empty($raw2)) {
                return '<p><strong>' . $this->t('更新内容') . '</strong></p><p>' . esc_html(str_replace('\\n', "\n", $raw2)) . '</p>';
            }
        }

        return '<p>' . esc_html($this->t('暂无更新日志。')) . '</p>';
    }
public function plugin_api_info($result, $action, $args)
    {
        // 只处理插件信息查询请求
        if ($action !== 'plugin_information') {
            return $result;
        }

        // 只响应本插件的查询
        // WordPress 传递的 slug 可能是短名称（zhuiyi-auto-cache-purge-bt）
        // 也可能是完整 basename（zhuiyi-auto-cache-purge-bt/zhuiyi-auto-cache-purge-bt.php）
        $basename = plugin_basename($this->plugin_file);
        if (empty($args->slug) || ($args->slug !== $this->plugin_slug && $args->slug !== $basename)) {
            return $result;
        }

        error_log('[Zhuiyi Cache Purge] plugins_api 触发: slug=' . $args->slug
            . ', action=' . $action . ', local_version=' . $this->current_version
            . ', tested=' . $this->tested_wp);

        $update_data = $this->get_update_data();
        if (!$update_data) {
            error_log('[Zhuiyi Cache Purge] plugins_api: 无远程数据');
            return $result;
        }
        error_log('[Zhuiyi Cache Purge] plugins_api: 远程 version=' . ($update_data['version'] ?? '无')
            . ', 有 description=' . (empty($update_data['description']) && empty($update_data['sections']['description']) ? '无' : '有')
            . ', 有 changelog=' . (empty($update_data['changelog']) && empty($update_data['sections']['changelog']) ? '无' : '有'));

        $name = !empty($this->plugin_name) ? $this->plugin_name : $this->plugin_slug;

        return (object) [
            'name'           => $name,
            'slug'           => $this->plugin_slug,
            // 版本/兼容性信息：本地头部读到的版本是当前安装版本，优先显示
            // 远程 JSON 可用于推送新版本信息，但弹窗应展示当前插件真实数据
            'version'        => $this->current_version ?: ($update_data['version'] ?? ''),
            'author'         => $args->author ?? '',
            'author_profile' => $args->author_url ?? '',
            'requires'       => $this->requires_wp ?: ($update_data['requires'] ?? ''),
            'requires_php'   => $this->requires_php ?: ($update_data['requires_php'] ?? ''),
            'tested'         => $this->tested_wp ?: ($update_data['tested'] ?? ''),
            'last_updated'   => $update_data['last_updated'] ?? $this->last_updated ?? '',
            'homepage'       => $this->get_project_url(),
            'download_link'  => $update_data['download_url'] ?? '',
            'sections'       => [
                // 描述：本地 fallback 有完整的特性介绍，优先级最高
                'description' => $this->get_default_description(),
                // 修订历史：优先用本地完整版本历史，\n 转为真实换行
                // 远程 JSON 的 changelog 只用于升级横幅（在 zhuiyi_get_changelog 中处理）
                'changelog'   => str_replace(
                        '\n', "\n",
                        $this->get_default_changelog()
                    ),
            ],
        ];
    }

    /**
     * 主题模式：提供更新详情弹窗信息（themes_api 过滤器）
     *
     * 当用户在后台「主题更新」页面点击"查看版本详情"时，
     * WordPress 会调用 themes_api('theme_information', ...)。
     * 如果主题不在 WordPress.org 上，需要此过滤器返回主题信息，
     * 否则弹窗可能显示错误或空白。
     *
     * @param false|object|array $result 默认返回 false
     * @param string             $action 操作类型，如 'theme_information'
     * @param object             $args   查询参数，包含 slug 等
     * @return object|false
     */
    public function theme_api_info($result, $action, $args)
    {
        // 只处理主题信息查询请求
        if ($action !== 'theme_information') {
            return $result;
        }

        // 只响应本主题的查询
        if (empty($args->slug) || $args->slug !== $this->plugin_slug) {
            return $result;
        }

        $update_data = $this->get_update_data();
        if (!$update_data) {
            return $result;
        }

        $theme_name = !empty($this->plugin_name) ? $this->plugin_name : $this->plugin_slug;

        return (object) [
            'name'           => $theme_name,
            'slug'           => $this->plugin_slug,
            'version'        => $update_data['version'],
            'author'         => $args->author ?? '',
            'requires'       => $update_data['requires'] ?? $this->requires_wp,
            'requires_php'   => $update_data['requires_php'] ?? $this->requires_php,
            'tested'         => $update_data['tested'] ?? $this->tested_wp,
            'last_updated'   => $update_data['last_updated'] ?? $this->last_updated ?? '',
            'homepage'       => $this->get_project_url(),
            'download_link'  => $update_data['download_url'],
            'sections'       => [
                'description' => $this->get_default_description(),
                'changelog'   => str_replace(
                        '\n', "\n",
                        $this->get_default_changelog()
                    ),
            ],
        ];
    }

    /**
     * 清理更新缓存（插件激活 / 主题切换时调用）
     */
    public function clear_update_cache()
    {
        delete_transient($this->cache_prefix . '_update_data');
    }

    /**
     * 更新完成后彻底清理缓存（插件 + 主题）
     *
     * @param WP_Upgrader $upgrader
     * @param array       $options
     */
    public function after_update($upgrader, $options)
    {
        if (empty($options['action']) || $options['action'] !== 'update') {
            return;
        }

        $type  = $options['type'];  // 'plugin' | 'theme'
        $items = isset($options[$type . 's']) ? (array) $options[$type . 's'] : [];

        foreach ($items as $item) {
            if ($type === 'theme' && ($item === $this->plugin_slug || basename($item) === $this->plugin_slug)) {
                wp_clean_themes_cache();
                delete_site_transient('update_themes');
                delete_transient($this->cache_prefix . '_update_data');
                break;
            }
            if ($type === 'plugin' && strpos($item, basename($this->plugin_file)) !== false) {
                wp_clean_plugins_cache();
                delete_transient($this->cache_prefix . '_update_data');
                break;
            }
        }
    }

    /* ======================================================================
     * 后台「检查更新」页面（不依赖任何前端框架）
     * ====================================================================== */

    /**
     * 注册后台子菜单
     */
    public function register_admin_page()
    {
        add_submenu_page(
            $this->menu_parent,
            $this->menu_title,
            $this->menu_title,
            'manage_options',
            $this->menu_slug,
            [$this, 'render_admin_page']
        );
    }

    /**
     * 调试通知：在后台顶部显示当前状态
     * 受 DEBUG 常量控制，设为 true 生效，false 静默
     */
    public function debug_notice()
    {
        echo '<div class="notice notice-success" style="background:#d4edda;border-left-color:#28a745;"><p>'
             . '<strong>Zhuiyi Auto Updater 已激活</strong>'
             . ' | type=' . esc_html($this->type)
             . ' | slug=' . esc_html($this->plugin_slug)
             . ' | update_url=' . esc_html($this->update_url ?: '(未配置)')
             . ' | menu_parent=' . esc_html($this->menu_parent ?: '(空)')
             . '</p></div>';
    }

    /**
     * 加载后台页面样式
     *
     * @param string $hook
     */
    public function enqueue_admin_assets($hook)
    {
        // 只在自己的页面加载（匹配钩子 slug 或 page GET 参数）
        $page = !empty($_GET['page']) ? $_GET['page'] : '';
        if (strpos($hook, $this->menu_slug) === false
            && strpos($page, $this->menu_slug) === false
            && strpos($page, 'upgrade') === false
            && strpos($page, 'update_check') === false
        ) {
            return;
        }

        // 基于 WordPress core 的 common.css，注入少量自定义样式
        wp_add_inline_style('common', '
            .wpu-card {
                background:#fff;border:1px solid #c3c4c7;border-radius:4px;
                padding:20px 24px;margin-bottom:16px;
                display:flex;flex-wrap:wrap;justify-content:space-between;
                align-items:center;gap:16px;
            }
            .wpu-card p:last-child {margin-bottom:0;}
            .wpu-badge {
                display:inline-block;padding:4px 12px;border-radius:3px;
                font-size:13px;font-weight:600;background:#f0f0f1;color:#3c434a;
            }
            .wpu-badge-current {background:#e6f0fa;}
            .wpu-badge-ok     {background:#d5f0d5;color:#006600;}
            .wpu-badge-new    {background:#f5d5d5;color:#b32d2e;}
            .wpu-source {
                background:#f0f0f1;padding:12px 16px;border:1px solid #c3c4c7;
                border-radius:4px;color:#646970;font-size:13px;
            }
            .wpu-source code {background:#fff;padding:1px 6px;border-radius:2px;}
        ');
    }

    /**
     * 渲染「检查更新」页面
     */
    public function render_admin_page()
    {
        /* 处理手动检查更新请求 */
        if (isset($_POST['wpu_check_now'])) {
            check_admin_referer('wpu_check_now_action');
            wp_clean_plugins_cache();
            wp_clean_themes_cache();
            delete_transient($this->cache_prefix . '_update_data');
            echo '<div class="notice notice-success is-dismissible"><p>'
                 . esc_html($this->t('已检查更新！请查看下方版本信息。'))
                 . '</p></div>';
        }

        // 如果 update_url 为空（头部未设置 Update URI 且未手动传入），给出友好提示
        if (empty($this->update_url)) {
            echo '<div class="notice notice-warning"><p>'
                 . esc_html($this->t('未配置更新源 URL。请在文件头部设置 Update URI 字段，或在代码中传入 update_url 参数。'))
                 . '</p></div>';
        }

        $current_version = $this->current_version;
        $update_data     = $this->get_update_data();
        $latest_version  = $update_data ? $update_data['version'] : $current_version;
        $has_update      = $update_data && version_compare($current_version, $update_data['version'], '<');
        $plugin_name     = !empty($this->plugin_name) ? $this->plugin_name : $this->plugin_slug;
        $badge_class     = $has_update ? 'wpu-badge-new' : 'wpu-badge-ok';
        $status_color    = $has_update ? '#b32d2e' : '#006600';
        $status_icon     = $has_update ? '⚠️' : '✅';
        $status_label    = $has_update
            ? $this->t('有新版本可用！')
            : $this->t('已是最新版本');
        $update_page     = admin_url($this->type === 'theme' ? 'themes.php' : 'plugins.php');
        $type_label      = $this->type === 'theme' ? $this->t('主题') : $this->t('插件');
    ?>
        <div class="wrap">
            <h1><?php echo esc_html($this->t('检查更新')); ?></h1>

            <div class="wpu-card">
                <div>
                    <p class="description" style="margin-bottom:4px;">
                        <strong><?php echo esc_html($plugin_name); ?></strong>
                    </p>
                    <p style="margin:8px 0;">
                        <span class="wpu-badge wpu-badge-current">
                            <?php echo esc_html(sprintf($this->t('当前版本 %s'), $current_version)); ?>
                        </span>
                        <span class="wpu-badge <?php echo $badge_class; ?>">
                            <?php echo esc_html(sprintf($this->t('最新版本 %s'), $latest_version)); ?>
                        </span>
                    </p>
                    <p style="margin:8px 0 0;color:<?php echo $status_color; ?>;font-weight:600;">
                        <?php echo $status_icon . ' ' . esc_html($status_label); ?>
                        <?php if ($has_update): ?>
                            <br><br>
                            <span style="font-size:14px;">
                                <strong>v<?php echo esc_html($latest_version); ?>
                                <?php if (!empty($update_data['last_updated'])):
                                    $_ts = strtotime($update_data['last_updated']);
                                    if ($_ts > 0):
                                ?>
                                    — <?php echo esc_html(date('Y-m-d', $_ts)); ?>
                                <?php endif; endif; ?></strong>
                            </span>
                            <?php
                            $update_changelog = $update_data['changelog'] ?? $update_data['sections']['changelog'] ?? '';
                            if (!empty($update_changelog)):
                            ?>
                                <br>
                                <span style="font-size:13px;color:#3c434a;">
                                    <?php echo wp_kses_post(nl2br(str_replace('\n', "\n", $update_changelog))); ?>
                                </span>
                            <?php endif; ?>
                            <br><br>
                            <?php
                                echo sprintf(
                                    $this->t('请在 <a href="%s">%s页面</a> 点击「更新」按钮。'),
                                    esc_url($update_page),
                                    $type_label
                                );
                            ?>
                        <?php endif; ?>
                    </p>
                </div>
                <form method="post" style="margin:0;flex-shrink:0;">
                    <?php wp_nonce_field('wpu_check_now_action'); ?>
                    <button type="submit" name="wpu_check_now" class="button button-primary">
                        <?php echo esc_html($this->t('检查更新')); ?>
                    </button>
                </form>
            </div>

            <div class="wpu-source">
                <strong><?php echo esc_html($this->t('更新源：')); ?></strong>
                <code><?php echo esc_url($this->update_url); ?></code>
                &nbsp;·&nbsp;
                <a href="<?php echo esc_url($this->update_url); ?>" target="_blank" rel="noopener">
                    <?php echo esc_html($this->t('查看详情 →')); ?>
                </a>
            </div>
        </div>
    <?php
    }

    /**
     * 渲染版本信息卡片（描述 + 修订历史）
     *
     * 在自定义升级页面回调中调用，扩充检查更新页面内容：
     *
     *   $updater->render_admin_page();
     *   $updater->render_version_info();
     *
     * @param bool $show_description 是否显示描述介绍
     * @param bool $show_changelog   是否显示修订历史
     */
    public function render_version_info($show_description = true, $show_changelog = true)
    {
        $plugin_name = !empty($this->plugin_name) ? $this->plugin_name : $this->plugin_slug;
        $update_data = $this->get_update_data();
        $remote_version = $update_data['version'] ?? '';
        $remote_tested  = $update_data['tested'] ?? '';
        $homepage_url   = !empty($this->plugin_uri) ? trailingslashit($this->plugin_uri) : '';

        // ── 版本兼容性信息 ──
        ?>
        <div style="background:#fff;border:1px solid #c3c4c7;box-shadow:0 1px 3px rgba(0,0,0,.04);padding:20px 24px;margin-top:20px;border-radius:4px;">
            <h2 style="margin-top:0;font-size:1.3em;padding-bottom:10px;border-bottom:1px solid #eee;">📋 <?php echo esc_html($this->t('版本信息')); ?></h2>
            <table class="form-table" style="margin:0;"><tbody>
                <tr><th style="width:180px;"><?php echo esc_html($this->t('当前版本')); ?></th><td><strong><?php echo esc_html($this->current_version ?: $this->t('未知')); ?></strong></td></tr>
                <?php if ($remote_version && version_compare($remote_version, $this->current_version, '>')): ?>
                <tr><th><?php echo esc_html($this->t('最新版本')); ?></th><td><strong style="color:#b32d2e;"><?php echo esc_html($remote_version); ?></strong> <span style="color:#646970;">(<?php echo esc_html($this->t('有可用更新')); ?>)</span></td></tr>
                <?php endif; ?>
                <tr><th><?php echo esc_html($this->t('最近更新')); ?></th><td><?php echo esc_html($this->last_updated ?: $this->t('未知')); ?></td></tr>
                <tr><th><?php echo esc_html($this->t('需要 WordPress 版本')); ?></th><td><?php echo esc_html($this->requires_wp ?: $this->t('未知')); ?> <?php echo esc_html($this->t('或更高版本')); ?></td></tr>
                <tr><th><?php echo esc_html($this->t('兼容至')); ?></th><td><?php echo esc_html($remote_tested ?: $this->tested_wp ?: $this->t('未知')); ?></td></tr>
                <tr><th><?php echo esc_html($this->t('要求 PHP 版本')); ?></th><td><?php echo esc_html($this->requires_php ?: $this->t('未知')); ?> <?php echo esc_html($this->t('或更高版本')); ?></td></tr>
                <?php if ($homepage_url): ?>
                <tr><th><?php echo esc_html($this->t('插件主页')); ?></th><td><a href="<?php echo esc_url($homepage_url); ?>" target="_blank"><?php echo esc_url($homepage_url); ?></a></td></tr>
                <?php endif; ?>
            </tbody></table>
        </div>

        <?php if ($show_description): ?>
        <?php $desc_html = $this->get_default_description(); if (!empty($desc_html)): ?>
        <div style="background:#fff;border:1px solid #c3c4c7;box-shadow:0 1px 3px rgba(0,0,0,.04);padding:20px 24px;margin-top:20px;border-radius:4px;">
            <h2 style="margin-top:0;font-size:1.3em;padding-bottom:10px;border-bottom:1px solid #eee;">📜 <?php echo esc_html($this->t('描述介绍')); ?></h2>
            <?php echo wp_kses_post($desc_html); ?>
        </div>
        <?php endif; endif; ?>

        <?php if ($show_changelog): ?>
        <?php $changelog_html = $this->get_default_changelog(); if (!empty($changelog_html)): ?>
        <div style="background:#fff;border:1px solid #c3c4c7;box-shadow:0 1px 3px rgba(0,0,0,.04);padding:20px 24px;margin-top:20px;border-radius:4px;">
            <h2 style="margin-top:0;font-size:1.3em;padding-bottom:10px;border-bottom:1px solid #eee;">📜 <?php echo esc_html($this->t('修订历史')); ?></h2>
            <?php echo wp_kses_post($changelog_html); ?>
        </div>
        <?php endif; endif; ?>
        <?php
    }

    /**
     * 在插件列表行追加"查看详情"链接
     */
    public function add_view_details_link($plugin_meta, $plugin_file)
    {
        $basename = plugin_basename($this->plugin_file);
        if ($basename !== $plugin_file) {
            return $plugin_meta;
        }

        $slug = $this->plugin_slug;
        $name = !empty($this->plugin_name) ? $this->plugin_name : $this->plugin_slug;
        $url  = self_admin_url(
            'plugin-install.php?tab=plugin-information&plugin='
            . urlencode($slug)
            . '&TB_iframe=true&width=600&height=550'
        );

        $plugin_meta[] = sprintf(
            '<a href="%s" class="thickbox open-plugin-details-modal" aria-label="%s">%s</a>',
            esc_url($url),
            esc_attr(sprintf(__('查看%s的详情'), $name)),
            __('查看详情')
        );

        return $plugin_meta;
    }
    }
}


/* ======================================================================
 * Zhuiyi_Theme_Plugin_Details — 插件列表"查看详情"链接模块
 * （已合并到 auto-updater.php 中，无需单独加载）
 * ====================================================================== */

if (!defined('ZHUIYI_PLUGIN_DETAILS_VERSION')) {
    // 当前文件版本 — 修改此文件时同步更新
    define('ZHUIYI_PLUGIN_DETAILS_VERSION', '1.0.1');
}

class Zhuiyi_Theme_Plugin_Details
{
    /** @var string 插件/主题主文件路径 */
    private $plugin_file;

    /** @var string slug（自动推导或手动指定，用于弹窗链接） */
    private $slug;

    /** @var string 插件 basename */
    private $basename;

    /** @var string 类型：plugin 或 theme */
    private $type;

    /** @var string 显示名称 */
    private $plugin_name;

    /** @var string 文本域（自动检测，用于翻译） */
    private $text_domain = '';

    /**
     * 构造函数
     *
     * @param array $args
     */
    public function __construct(array $args = [])
    {
        $this->plugin_file = $args['plugin_file'] ?? '';
        $this->slug        = $args['menu_slug'] ?? '';
        $this->plugin_name = $args['plugin_name'] ?? '';

        if (empty($this->plugin_file)) {
            return;
        }

        // 自动识别类型
        $this->type = $this->detect_type();

        // slug 自动推导
        if (empty($this->slug)) {
            $this->slug = $this->detect_slug();
        }

        // basename
        $this->basename = plugin_basename($this->plugin_file);

        // 自动检测文本域（用于翻译）
        $this->text_domain = $this->detect_text_domain();

        // 注册钩子
        $this->register_hooks();
    }

    /**
     * 自动检测文本域
     *
     * @return string
     */
    private function detect_text_domain()
    {
        if ($this->type === 'theme') {
            $theme = wp_get_theme(basename(dirname($this->plugin_file)));
            if ($theme->exists()) {
                $domain = $theme->get('TextDomain');
                if (!empty($domain)) {
                    return $domain;
                }
            }

        }

        if ($this->type === 'plugin' && function_exists('get_file_data')) {
            $header = get_file_data($this->plugin_file, ['text_domain' => 'Text Domain']);
            $domain = $header['text_domain'] ?? '';
            if (!empty($domain)) {
                return $domain;
            }
        }

        return '';
    }

    /**
     * 翻译辅助：有文本域时走 i18n，否则直接返回原文
     *
     * @param  string $text
     * @return string
     */
    private function t($text)
    {
        if ($this->text_domain) {
            return __($text, $this->text_domain);
        }
        return $text;
    }

    /* ======================================================================
     * 环境检测
     * ====================================================================== */

    private function detect_type()
    {
        if (defined('WP_PLUGIN_DIR')) {
            $plugin_dir = str_replace('\\', '/', WP_PLUGIN_DIR);
            $file       = str_replace('\\', '/', $this->plugin_file);
            if ($plugin_dir && strpos($file, $plugin_dir) === 0) {
                return 'plugin';
            }
        }
        if (defined('WPMU_PLUGIN_DIR')) {
            $mu_dir = str_replace('\\', '/', WPMU_PLUGIN_DIR);
            $file   = str_replace('\\', '/', $this->plugin_file);
            if ($mu_dir && strpos($file, $mu_dir) === 0) {
                return 'plugin';
            }
        }
        if (function_exists('get_theme_root')) {
            $theme_root = str_replace('\\', '/', get_theme_root());
            $file       = str_replace('\\', '/', $this->plugin_file);
            if ($theme_root && strpos($file, $theme_root) === 0) {
                return 'theme';
            }
        }
        return 'plugin';
    }

    /**
     * 自动推导 slug（插件：目录名；主题：目录名）
     */
    private function detect_slug()
    {
        if ($this->type === 'theme') {
            return basename(dirname($this->plugin_file));
        }
        $basename = plugin_basename($this->plugin_file);
        $slug     = dirname($basename);
        return $slug === '.' ? basename($basename, '.php') : $slug;
    }

    /* ======================================================================
     * 钩子注册
     * ====================================================================== */

    private function register_hooks()
    {
        // 插件专属功能：plugin list 中的"查看详情"链接
        if ($this->type === 'plugin') {
            add_filter('plugin_row_meta', [$this, 'add_view_details_link'], 10, 2);
        }
        // 主题在弹窗中同样需要支持（详情内容由 auto-updater 的 theme_api 提供）
    }

    /* ======================================================================
     * 查看详情链接（插件列表页）
     * ====================================================================== */

    /**
     * 在插件列表行追加"查看详情"链接
     */
    public function add_view_details_link($plugin_meta, $plugin_file)
    {
        if ($this->basename !== $plugin_file) {
            return $plugin_meta;
        }

        $url = self_admin_url(
            'plugin-install.php?tab=plugin-information&plugin='
            . urlencode($this->slug)
            . '&TB_iframe=true&width=600&height=550'
        );

        $plugin_meta[] = sprintf(
            '<a href="%s" class="thickbox open-plugin-details-modal" aria-label="%s">%s</a>',
            esc_url($url),
            esc_attr(sprintf($this->t('查看%s的详情'), $this->plugin_name ?: $this->slug)),
            $this->t('查看详情')
        );

        return $plugin_meta;
    }
}

/**
 * 从文件头部 Changelog 字段解析版本历史 HTML
 *
 * 文件头部格式示例：
 *   Changelog:         v1.0.0\n- 功能A\n- 功能B\n\nv0.9.0\n- 修复C
 *
 * 每条版本记录用双换行 \n\n 分隔，版本号后可选加 | 日期。
 *
 * @param  string $file 插件/主题主文件路径（留空自动检测）
 * @return string HTML
 */
function zhuiyi_parse_changelog($file = '')
{
    // 如果没传文件路径，尝试从调用堆栈找
    if (empty($file)) {
        // 从 auto-updater 实例获取
        $updater = class_exists('Zhuiyi_Auto_Updater')
            ? Zhuiyi_Auto_Updater::get_instance()
            : null;
        if ($updater) {
            $file = $updater->plugin_file;
        }
    }

    $html   = '';
    $raw    = '';

    if (!empty($file) && function_exists('get_file_data')) {
        $header = get_file_data($file, ['changelog' => 'Changelog']);
        $raw    = $header['changelog'] ?? '';
    }

    if (empty($raw)) {
        return $html;
    }

    // 将 \n 字面量转为真实换行
    $raw = str_replace('\n', "\n", $raw);

    // 按版本号分隔（如 v1.0.0、2.0.0）
    $blocks = preg_split('/\n(?=\d+\.\d+\.\d+\s*\|?)/', $raw);

    foreach ($blocks as $block) {
        $block = trim($block);
        if (empty($block)) {
            continue;
        }

        $lines  = explode("\n", $block);
        $header = array_shift($lines);
        $parts  = explode('|', $header);
        $ver    = trim($parts[0]);
        $date   = isset($parts[1]) ? trim($parts[1]) : '';
        $v      = strpos($ver, 'v') === 0 ? $ver : 'v' . $ver;
        $d      = $date ? ' (' . esc_html($date) . ')' : '';

        $html .= '<p><strong>' . esc_html($v) . '</strong>' . $d . '</p><ul>';
        foreach ($lines as $item) {
            $item = trim($item);
            if (!empty($item)) {
                $html .= '<li>' . esc_html(ltrim($item, '- ')) . '</li>';
            }
        }
        $html .= '</ul>';
    }

    return $html;
}

/**
 * 格式化升级提示横幅 HTML（用于弹窗顶部）
 *
 * @param  string $remote_version  即将升级到的版本号
 * @param  string $remote_changelog 该版本的更新内容
 * @param  string $last_updated    发布日期
 * @return string
 */
function zhuiyi_format_upgrade_banner($remote_version, $remote_changelog = '', $last_updated = '')
{
    $ver_title = 'v' . esc_html($remote_version) . ($last_updated ? ' — ' . $last_updated : '');
    $html      = '<p><strong>──────────────────────</strong></p>'
               . '<p><strong>⬆ ' . sprintf('即将升级到 %s', $ver_title) . '</strong></p>';

    if (!empty($remote_changelog)) {
        $html .= '<p>' . wp_kses_post(nl2br(str_replace('\n', "\n", $remote_changelog))) . '</p>';
    }

    $html .= '<p><strong>──────────────────────</strong></p>';
    return $html;
}


/**
 * 获取更新日志 HTML（含升级横幅 + 全部版本历史）
 * 升级内容从远程 JSON 读取，版本历史从文件头部 Version History 字段读取。
 *
 * @param  string $file 插件/主题主文件路径（留空自动检测）
 * @return string
 */
function zhuiyi_get_changelog($file = '') {
    if (empty($file)) {
        $updater = class_exists('Zhuiyi_Auto_Updater')
            ? Zhuiyi_Auto_Updater::get_instance()
            : null;
        if ($updater) {
            $file = $updater->plugin_file;
        }
    }
    if (empty($file)) {
        return '';
    }

    $html      = '';
    $local_ver = '';
    if (function_exists('get_file_data')) {
        $header    = get_file_data($file, ['version' => 'Version']);
        $local_ver = $header['version'] ?? '0';
    }

    // 升级横幅（有远程新版时显示）
    if (class_exists('Zhuiyi_Auto_Updater') && !empty($file)) {
        $slug = basename(dirname($file));
        $updater = Zhuiyi_Auto_Updater::get_instance($slug);
        if ($updater) {
            $data = $updater->get_update_data();
            if ($data && !empty($data['version']) && version_compare($data['version'], $local_ver, '>')) {
                $remote_changelog = $data['changelog'] ?? $data['sections']['changelog'] ?? '';
                $last_updated     = isset($data['last_updated']) ? date('Y-m-d', strtotime($data['last_updated'])) : '';
                $html .= zhuiyi_format_upgrade_banner($data['version'], $remote_changelog, $last_updated);
            }
        }
    }

    // 全部版本历史（从头部 Version History 字段读取）
    if (function_exists('get_file_data')) {
        $header = get_file_data($file, ['version_history' => 'Version History']);
        $raw    = $header['version_history'] ?? '';
        if (!empty($raw)) {
            $html .= str_replace('\n', "
", $raw);
        }
    }

    return $html;
}

/**
 * 获取产品描述 HTML（从文件头部 Detail Description 字段读取）
 *
 * @param  string $file 插件/主题主文件路径（留空自动检测）
 * @return string
 */
function zhuiyi_get_description($file = '') {
    if (empty($file)) {
        $updater = class_exists('Zhuiyi_Auto_Updater')
            ? Zhuiyi_Auto_Updater::get_instance()
            : null;
        if ($updater) {
            $file = $updater->plugin_file;
        }
    }

    if (!empty($file) && function_exists('get_file_data')) {
        $header = get_file_data($file, ['detail_description' => 'Detail Description']);
        $raw    = $header['detail_description'] ?? '';
        if (!empty($raw)) {
            return str_replace('\n', "
", $raw);
        }
    }

    // 后备
    return '';
}
