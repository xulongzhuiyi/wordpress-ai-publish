<?php

/**
 * ============================================================
 * 模块：后台菜单与设置页面 (Admin Menu & Settings)
 * 文件：includes/admin-menu.php
 * ============================================================
 *
 * 作用：
 *   - 注册 WordPress 后台菜单页（顶级菜单）
 *   - 注册 Settings API（options 组 + sanitize 回调）
 *   - 渲染完整的设置页面 HTML（含 8 个 Tab）
 *   - 注册并入队后台 JS/CSS，将配置数据传递给前端
 *
 * 输出（页面 HTML 含以下 Tab）：
 *   #tab-api       → API 配置（api_key, base_url, model, max_tokens, temperature）
 *   #tab-content   → 内容配置（目标语言, 批次大小, 自动标签, 输出方式）
 *   #tab-siteinfo  → 网站信息（site_intro, content_purpose, site_context）
 *   #tab-categories→ 分类配置（分类表格, 权重, 关键词）
 *   #tab-prompt    → 指令模板（title_requirements, summary_requirements）
 *   #tab-publish   → 自动发布设置（daily_post_times, featured_image_ids, article_max_tokens）
 *   #tab-generate  → 生成控制（generation_count, 进度条, 结果表格）
 *   #tab-log       → 运行日志（textarea）
 *
 * 如何调用：
 *   require_once plugin_dir_path(__FILE__) . 'includes/admin-menu.php';
 *   // 此文件 require 后自动执行 add_action，无需手动调用
 *
 * 依赖模块：
 *   - includes/config.php  （wp_ai_merge_config_with_defaults, wp_ai_publish_sanitize_config, WP_AI_DEBUG）
 * ============================================================
 */

if (!defined('ABSPATH')) {
  exit;
}

// ---------------------------------------------------------------------------
// 菜单注册
// ---------------------------------------------------------------------------

add_action('admin_menu', 'wp_ai_publish_admin_menu');
add_action('admin_init', 'wp_ai_publish_register_settings');
add_action('admin_enqueue_scripts', 'wp_ai_publish_admin_scripts');
add_action('admin_footer', 'wp_ai_publish_tailwind_scope_style');
add_filter('admin_body_class', 'wp_ai_publish_admin_body_class');
add_action('enqueue_block_editor_assets', 'wp_ai_publish_geo_sidebar_assets');
add_action('wp_ajax_wp_ai_delete_prompt_template', 'wp_ai_delete_prompt_template_callback');

/**
 * 注册顶级后台菜单页。
 *
 * @return void
 */
function wp_ai_publish_admin_menu(): void
{
  add_menu_page(
    __('AI 发布', 'wp-ai-publish'),
    __('AI 发布', 'wp-ai-publish'),
    'manage_options',
    'wp-ai-publish',
    'wp_ai_publish_tasks_page',
    'dashicons-admin-generic',
    60
  );

  add_submenu_page(
    'wp-ai-publish',
    __('任务管理', 'wp-ai-publish'),
    __('任务管理', 'wp-ai-publish'),
    'manage_options',
    'wp-ai-publish',
    'wp_ai_publish_tasks_page'
  );

  add_submenu_page(
    'wp-ai-publish',
    __('生成结果', 'wp-ai-publish'),
    __('生成结果', 'wp-ai-publish'),
    'manage_options',
    'wp-ai-publish-results',
    'wp_ai_publish_results_page'
  );

  add_submenu_page(
    'wp-ai-publish',
    __('API 配置', 'wp-ai-publish'),
    __('API 配置', 'wp-ai-publish'),
    'manage_options',
    'wp-ai-publish-api',
    'wp_ai_publish_api_page'
  );

  add_submenu_page(
    'wp-ai-publish',
    __('指令模板', 'wp-ai-publish'),
    __('指令模板', 'wp-ai-publish'),
    'manage_options',
    'wp-ai-publish-prompt',
    'wp_ai_publish_prompt_page'
  );

  add_submenu_page(
    'wp-ai-publish',
    __('运行日志', 'wp-ai-publish'),
    __('运行日志', 'wp-ai-publish'),
    'manage_options',
    'wp-ai-publish-log',
    'wp_ai_publish_log_page'
  );

  add_submenu_page(
    'wp-ai-publish',
    __('使用教程', 'wp-ai-publish'),
    __('使用教程', 'wp-ai-publish'),
    'manage_options',
    'wp-ai-publish-tutorial',
    'wp_ai_publish_tutorial_page'
  );
}

/**
 * 注册 Settings API（选项组 + sanitize 回调）。
 *
 * @return void
 */
function wp_ai_publish_register_settings(): void
{
  register_setting(
    'wp_ai_publish_options',
    'wp_ai_publish_config',
    'wp_ai_publish_sanitize_config'
  );
}

// ---------------------------------------------------------------------------
// 脚本/样式入队
// ---------------------------------------------------------------------------

/**
 * 获取当前后台页面 slug。
 *
 * @return string
 */
function wp_ai_publish_current_admin_page(): string
{
  return isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
}

/**
 * 推导在线更新子菜单的 page slug，与通用升级组件保持一致。
 *
 * @return string
 */
function wp_ai_publish_get_update_page_slug(): string
{
  $plugin_file = defined('WP_AI_PUBLISH_FILE')
    ? WP_AI_PUBLISH_FILE
    : dirname(__DIR__) . '/wordpress-ai-publish.php';
  $basename = function_exists('plugin_basename') ? plugin_basename($plugin_file) : basename($plugin_file);
  $slug = dirname($basename);
  if ($slug === '.' || $slug === '') {
    $slug = basename($basename, '.php');
  }
  return $slug . '_update_check';
}

/**
 * 为在线更新页添加仅用于兼容样式的 body class。
 *
 * @param string|array<string> $classes 现有 body class
 * @return string
 */
function wp_ai_publish_admin_body_class($classes): string
{
  $classes = is_array($classes) ? implode(' ', $classes) : (string) $classes;
  if (wp_ai_publish_current_admin_page() === wp_ai_publish_get_update_page_slug()) {
    $classes = trim($classes . ' wp-ai-update-compat');
  }
  return $classes;
}

/**
 * 入队后台 JS 和 CSS（仅在本插件页面加载）。
 *
 * 将 WordPress 分类列表、ajax_url、nonce 通过 wp_localize_script 传给前端。
 *
 * @param  string $hook 当前后台页面 hook 名
 * @return void
 */
function wp_ai_publish_admin_scripts(string $hook): void
{
  $page = wp_ai_publish_current_admin_page();
  $update_slug = wp_ai_publish_get_update_page_slug();
  $is_plugin_page = strpos($hook, 'wp-ai-publish') !== false || strpos($page, 'wp-ai-publish') === 0;
  $is_update_page = strpos($hook, $update_slug) !== false || $page === $update_slug;

  if (!$is_plugin_page && !$is_update_page) {
    return;
  }

  // 更新页仅加载作用域兼容样式，不改通用升级组件或引入表格脚本。
  if ($is_update_page && !$is_plugin_page) {
    wp_enqueue_style(
      'wp-ai-publish-css',
      plugins_url('admin.css', dirname(__FILE__)),
      [],
      filemtime(plugin_dir_path(dirname(__FILE__)) . 'admin.css')
    );
    return;
  }

  // 媒体库（特色图片选择器需要）
  wp_enqueue_media();

  $is_results_page = ($page === 'wp-ai-publish-results');

  // Tailwind v4 浏览器构建：配合 admin_footer 中的 theme + utilities 样式，
  // 不加载全局 Preflight，避免重置 WordPress 后台原生样式。
  wp_enqueue_script(
    'wp-ai-tailwind-browser',
    'https://registry.npmmirror.com/@tailwindcss/browser/4.3.3/files/dist/index.global.js',
    [],
    null,
    true
  );

  wp_enqueue_style(
    'wp-ai-fontawesome',
    'https://cdn.bootcdn.net/ajax/libs/font-awesome/7.0.0/css/all.min.css',
    [],
    null
  );

  $script_deps = ['jquery', 'wp-i18n'];

  if ($is_results_page) {
    wp_enqueue_style(
      'wp-ai-tabulator-css',
      'https://cdn.bootcdn.net/ajax/libs/tabulator/6.3.0/css/tabulator.min.css',
      [],
      null
    );
    wp_enqueue_script(
      'wp-ai-tabulator',
      'https://cdn.bootcdn.net/ajax/libs/tabulator/6.3.0/js/tabulator.min.js',
      [],
      null,
      true
    );
    $script_deps[] = 'wp-ai-tabulator';
  }

  wp_enqueue_script(
    'wp-ai-publish-js',
    plugin_dir_url(dirname(__FILE__)) . 'admin.js',
    $script_deps,
    filemtime(plugin_dir_path(dirname(__FILE__)) . 'admin.js'),
    true
  );

  wp_enqueue_script(
    'wp-ai-alpine',
    'https://cdn.bootcdn.net/ajax/libs/alpinejs/3.14.1/cdn.min.js',
    ['wp-ai-publish-js'],
    null,
    true
  );

  wp_set_script_translations('wp-ai-publish-js', 'wp-ai-publish');

  // 分类列表传给 JS（用于分类下拉和表格分配）
  $cats     = get_categories(['hide_empty' => false]);
  $cat_list = [];
  foreach ($cats as $c) {
    $cat_list[] = ['id' => $c->term_id, 'name' => $c->name];
  }

  wp_localize_script('wp-ai-publish-js', 'wp_ai', [
    'ajax_url'   => admin_url('admin-ajax.php'),
    'nonce'      => wp_create_nonce('wp_ai_nonce'),
    'categories' => $cat_list,
  ]);

  wp_enqueue_style(
    'wp-ai-publish-css',
    plugins_url('admin.css', dirname(__FILE__)),
    [],
    filemtime(plugin_dir_path(dirname(__FILE__)) . 'admin.css')
  );

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][admin-menu] 脚本已入队，分类数=' . count($cat_list));
  }
}

/**
 * 仅输出 Tailwind theme + utilities，显式排除 Preflight，
 * 防止浏览器构建重置 WordPress 后台原生样式。
 */
function wp_ai_publish_tailwind_scope_style(): void
{
  $page = wp_ai_publish_current_admin_page();
  if (strpos($page, 'wp-ai-publish') !== 0) {
    return;
  }

  echo '<style type="text/tailwindcss">'
    . '@layer theme, base, components, utilities;'
    . '@import "tailwindcss/theme.css" layer(theme);'
    . '@import "tailwindcss/utilities.css" layer(utilities);'
    . '</style>' . "\n";
  ?>
  <div class="wp-ai-admin">
    <div id="wp_ai_confirm_modal" class="fixed inset-0 z-[90] hidden items-center justify-center bg-[var(--wpa-overlay)] p-4" role="dialog" aria-modal="true" aria-labelledby="wp_ai_confirm_title">
      <div id="wp_ai_confirm_overlay" class="absolute inset-0"></div>
      <div class="relative w-[min(100%-2rem,28rem)] rounded-[var(--wpa-radius-surface)] bg-white p-6 shadow-[var(--wpa-shadow-md)]">
        <div class="flex items-start gap-3">
          <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[var(--wpa-error-bg)] text-[var(--wpa-error)]">
            <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
          </div>
          <div class="min-w-0">
            <h2 id="wp_ai_confirm_title" class="text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('请确认', 'wp-ai-publish'); ?></h2>
            <p id="wp_ai_confirm_message" class="mt-2 text-sm leading-6 text-[var(--wpa-text-secondary)]"></p>
          </div>
        </div>
        <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
          <button type="button" id="wp_ai_confirm_cancel" class="inline-flex min-h-9 items-center justify-center rounded-[var(--wpa-radius-control)] bg-[var(--wpa-surface-muted)] px-3.5 py-2 text-sm font-semibold text-[var(--wpa-text)] shadow-[var(--wpa-shadow-xs)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2"><?php esc_html_e('取消', 'wp-ai-publish'); ?></button>
          <button type="button" id="wp_ai_confirm_ok" class="inline-flex min-h-9 items-center justify-center rounded-[var(--wpa-radius-control)] bg-[var(--wpa-error-bg)] px-3.5 py-2 text-sm font-semibold text-[var(--wpa-error)] hover:bg-[#f9e1e3] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2"><?php esc_html_e('确认', 'wp-ai-publish'); ?></button>
        </div>
      </div>
    </div>
    <div id="wp_ai_toast" class="wp-ai-toast" role="status" aria-live="polite"></div>
  </div>
  <?php
}

/**
 * 在 Gutenberg 编辑器中入队 GEO 侧边栏脚本和样式。
 *
 * @return void
 */
function wp_ai_publish_geo_sidebar_assets(): void
{
  // 仅限文章编辑页面
  $screen = get_current_screen();
  if (!$screen || $screen->base !== 'post') {
    return;
  }

  $plugin_url = plugin_dir_url(dirname(__FILE__));

  // 侧边栏样式
  wp_enqueue_style(
    'wp-ai-geo-sidebar-css',
    $plugin_url . 'assets/geo-sidebar.css',
    [],
    filemtime(plugin_dir_path(dirname(__FILE__)) . 'assets/geo-sidebar.css')
  );

  // 侧边栏 JS（依赖 Gutenberg 组件）
  wp_enqueue_script(
    'wp-ai-geo-sidebar-js',
    $plugin_url . 'assets/geo-sidebar.js',
    [
      'wp-plugins',
      'wp-edit-post',
      'wp-element',
      'wp-data',
      'wp-components',
      'wp-i18n',
      'jquery',
    ],
    filemtime(plugin_dir_path(dirname(__FILE__)) . 'assets/geo-sidebar.js'),
    true
  );

  // 传递 AJAX 参数给侧边栏（含语言列表）
  $lang_list = [];
  if (function_exists('wp_ai_publish_get_languages')) {
    foreach (wp_ai_publish_get_languages() as $code => $name) {
      $lang_list[] = ['value' => $name, 'label' => $name];
    }
  }
  wp_localize_script('wp-ai-geo-sidebar-js', 'wp_ai', [
    'ajax_url'      => admin_url('admin-ajax.php'),
    'nonce'         => wp_create_nonce('wp_ai_nonce'),
    'site_language' => function_exists('wp_ai_publish_get_site_language') ? wp_ai_publish_get_site_language() : '中文(简体)',
    'languages'     => $lang_list,
  ]);

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][geo-sidebar] Gutenberg 侧边栏脚本已入队');
  }
}

// ---------------------------------------------------------------------------
// 设置页面渲染
// ---------------------------------------------------------------------------

/**
 * 渲染任务管理页面（CRUD）。
 */
function wp_ai_publish_tasks_page(): void
{
  if (!current_user_can('manage_options')) {
    return;
  }

  $config = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  $tasks  = $config['tasks'] ?? [];

  $mode    = isset($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : 'list';
  $task_id = isset($_GET['task_id']) ? sanitize_text_field(wp_unslash($_GET['task_id'])) : '';

  $page_url = admin_url('admin.php?page=wp-ai-publish');

  if ($mode === 'list') {
    wp_ai_publish_render_task_list($tasks, $page_url);
  } else {
    wp_ai_publish_render_task_form($tasks, $task_id, $mode, $config);
  }
}

/**
 * 获取任务状态标签文本和样式。
 *
 * @param  array<string, mixed> $task
 * @return array{text: string, color: string, bg_color: string, class: string, icon: string}
 */
function wp_ai_get_task_status_badge(array $task): array
{
  $settings = $task['publish_settings'] ?? [];

  if (!empty($settings['paused'])) {
    return [
      'text' => __('[已暂停]', 'wp-ai-publish'),
      'color' => '#8a4f00',
      'bg_color' => '#fff8e5',
      'class' => 'wpa-status-warning',
      'icon' => 'fa-circle-pause',
    ];
  }

  $schedule_end = $settings['schedule_end'] ?? '';
  if ($schedule_end !== '' && current_time('Y-m-d H:i') > $schedule_end) {
    return [
      'text' => __('[已结束]', 'wp-ai-publish'),
      'color' => '#50575e',
      'bg_color' => '#f6f7f7',
      'class' => 'wpa-status-neutral',
      'icon' => 'fa-circle-stop',
    ];
  }

  return [
    'text' => __('[进行中]', 'wp-ai-publish'),
    'color' => '#135e96',
    'bg_color' => '#eaf3fb',
    'class' => 'wpa-status-info',
    'icon' => 'fa-circle-play',
  ];
}

/**
 * 渲染任务列表视图。
 */
function wp_ai_publish_render_task_list(array $tasks, string $page_url): void
{
  $total  = count($tasks);
  $active = 0;
  $paused = 0;
  $ended  = 0;
  foreach ($tasks as $task) {
    $settings = $task['publish_settings'] ?? [];
    if (!empty($settings['paused'])) {
      $paused++;
    } elseif (!empty($settings['schedule_end']) && current_time('Y-m-d H:i') > $settings['schedule_end']) {
      $ended++;
    } else {
      $active++;
    }
  }
?>
  <div id="wp-ai-main" tabindex="-1" class="wrap wp-ai-admin">
    <a href="#wp-ai-main" class="wpa-skip-link"><?php esc_html_e('跳到主内容', 'wp-ai-publish'); ?></a>
    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
      <div>
        <h1 class="text-2xl font-semibold leading-8 text-[var(--wpa-text)]"><?php esc_html_e('任务管理', 'wp-ai-publish'); ?></h1>
        <p class="mt-1 max-w-3xl text-sm leading-6 text-[var(--wpa-text-secondary)]"><?php esc_html_e('不同任务可以拥有独立的分类、关键词、指令模板及发布频率。手动模式通过按钮执行；自动模式会按设定计划后台执行。', 'wp-ai-publish'); ?></p>
      </div>
      <a href="<?php echo esc_url(add_query_arg('action', 'new', $page_url)); ?>" class="inline-flex min-h-9 shrink-0 items-center justify-center gap-2 rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary)] px-3.5 py-2 text-sm font-semibold text-white shadow-[var(--wpa-shadow-xs)] transition-colors duration-150 hover:bg-[var(--wpa-primary-hover)] active:bg-[var(--wpa-primary-active)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2">
        <i class="fa-solid fa-plus" aria-hidden="true"></i>
        <span><?php esc_html_e('添加新任务', 'wp-ai-publish'); ?></span>
      </a>
    </div>

    <?php settings_errors('wp_ai_publish_options'); ?>

    <div class="mt-5 grid grid-cols-2 gap-3 rounded-[var(--wpa-radius-surface)] bg-[var(--wpa-surface)] p-4 shadow-[var(--wpa-shadow-sm)] lg:grid-cols-4">
      <div class="rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-3">
        <div class="text-xs font-medium text-[var(--wpa-text-muted)]"><?php esc_html_e('任务总数', 'wp-ai-publish'); ?></div>
        <div class="mt-1 text-lg font-semibold tabular-nums text-[var(--wpa-text)]"><?php echo esc_html((string) $total); ?></div>
      </div>
      <div class="rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-3">
        <div class="text-xs font-medium text-[var(--wpa-text-muted)]"><?php esc_html_e('进行中', 'wp-ai-publish'); ?></div>
        <div class="mt-1 text-lg font-semibold tabular-nums text-[var(--wpa-info)]"><?php echo esc_html((string) $active); ?></div>
      </div>
      <div class="rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-3">
        <div class="text-xs font-medium text-[var(--wpa-text-muted)]"><?php esc_html_e('已暂停', 'wp-ai-publish'); ?></div>
        <div class="mt-1 text-lg font-semibold tabular-nums text-[var(--wpa-warning)]"><?php echo esc_html((string) $paused); ?></div>
      </div>
      <div class="rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-3">
        <div class="text-xs font-medium text-[var(--wpa-text-muted)]"><?php esc_html_e('已结束', 'wp-ai-publish'); ?></div>
        <div class="mt-1 text-lg font-semibold tabular-nums text-[var(--wpa-text-secondary)]"><?php echo esc_html((string) $ended); ?></div>
      </div>
    </div>

    <div class="mt-5 overflow-hidden rounded-[var(--wpa-radius-surface)] bg-[var(--wpa-surface)] shadow-[var(--wpa-shadow-sm)]">
      <?php if (empty($tasks)): ?>
        <div class="p-8 text-center">
          <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[var(--wpa-surface-muted)] text-[var(--wpa-text-muted)]">
            <i class="fa-solid fa-inbox text-lg" aria-hidden="true"></i>
          </div>
          <h2 class="mt-3 text-base font-semibold text-[var(--wpa-text)]"><?php esc_html_e('暂无任务', 'wp-ai-publish'); ?></h2>
          <p class="mt-1 text-sm text-[var(--wpa-text-secondary)]"><?php esc_html_e('创建第一个任务后，可在这里查看状态和发布计划。', 'wp-ai-publish'); ?></p>
          <a href="<?php echo esc_url(add_query_arg('action', 'new', $page_url)); ?>" class="mt-4 inline-flex min-h-9 items-center justify-center gap-2 rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary)] px-3.5 py-2 text-sm font-semibold text-white shadow-[var(--wpa-shadow-xs)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2"><?php esc_html_e('添加新任务', 'wp-ai-publish'); ?></a>
        </div>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="hidden w-full min-w-[900px] text-left text-sm md:table">
            <thead class="bg-[var(--wpa-surface-muted)] text-xs font-semibold text-[var(--wpa-text-secondary)]">
              <tr>
                <th class="px-4 py-3"><?php esc_html_e('任务名称', 'wp-ai-publish'); ?></th>
                <th class="px-4 py-3"><?php esc_html_e('状态', 'wp-ai-publish'); ?></th>
                <th class="px-4 py-3"><?php esc_html_e('执行模式', 'wp-ai-publish'); ?></th>
                <th class="px-4 py-3"><?php esc_html_e('发布频率', 'wp-ai-publish'); ?></th>
                <th class="px-4 py-3"><?php esc_html_e('关联模板', 'wp-ai-publish'); ?></th>
                <th class="px-4 py-3 text-right"><?php esc_html_e('操作', 'wp-ai-publish'); ?></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-[var(--wpa-border-subtle)]">
              <?php foreach ($tasks as $id => $task):
                $execution_mode = $task['publish_settings']['execution_mode'] ?? 'manual';
                $mode_text = $execution_mode === 'auto' ? __('自动模式', 'wp-ai-publish') : __('手动模式', 'wp-ai-publish');
                $schedule = $task['publish_settings']['schedule_type'] ?? 'daily';
                $schedule_text = $schedule === 'weekly' ? __('每周发布', 'wp-ai-publish') : ($schedule === 'monthly' ? __('每月发布', 'wp-ai-publish') : __('每日发布', 'wp-ai-publish'));
                $badge = wp_ai_get_task_status_badge($task);
                $is_paused = !empty($task['publish_settings']['paused']);
                $schedule_end = $task['publish_settings']['schedule_end'] ?? '';
                $is_ended = ($schedule_end !== '' && current_time('Y-m-d H:i') > $schedule_end);
                $edit_url = add_query_arg(['action' => 'edit', 'task_id' => $id], $page_url);
                $copy_url = add_query_arg(['action' => 'new', 'copy_id' => $id], $page_url);
                $results_url = admin_url('admin.php?page=wp-ai-publish-results&task_id=' . $id);
                $daily_times = $task['publish_settings']['daily_post_times'] ?? [];
                $schedule_detail = $schedule === 'daily' && !empty($daily_times) ? implode(' · ', $daily_times) : ($task['publish_settings']['schedule_time'] ?? '');
              ?>
                <tr class="wpa-task-item align-middle hover:bg-[var(--wpa-surface-hover)]">
                  <td class="px-4 py-3">
                    <div class="font-semibold text-[var(--wpa-text)]"><?php echo esc_html($task['name'] ?? $id); ?></div>
                    <div class="mt-0.5 text-xs text-[var(--wpa-text-muted)]"><?php echo esc_html($id); ?></div>
                  </td>
                  <td class="px-4 py-3">
                    <span class="wpa-status-badge <?php echo esc_attr($badge['class']); ?>">
                      <i class="fa-solid <?php echo esc_attr($badge['icon']); ?>" aria-hidden="true"></i>
                      <span><?php echo esc_html(trim($badge['text'], '[]')); ?></span>
                    </span>
                  </td>
                  <td class="px-4 py-3 text-[var(--wpa-text-secondary)]"><?php echo esc_html($mode_text); ?></td>
                  <td class="px-4 py-3">
                    <div class="font-medium text-[var(--wpa-text)]"><?php echo esc_html($schedule_text); ?></div>
                    <?php if ($schedule_detail): ?><div class="mt-0.5 text-xs text-[var(--wpa-text-muted)]"><?php echo esc_html($schedule_detail); ?></div><?php endif; ?>
                  </td>
                  <td class="px-4 py-3 text-[var(--wpa-text-secondary)]"><?php echo esc_html($task['prompt_template_id'] ?? 'default'); ?></td>
                  <td class="px-4 py-3">
                    <div class="flex items-center justify-end gap-2">
                      <a href="<?php echo esc_url($results_url); ?>" class="inline-flex min-h-8 items-center gap-1.5 rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary)] px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-[var(--wpa-primary-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2">
                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                        <span><?php esc_html_e('查看结果', 'wp-ai-publish'); ?></span>
                      </a>
                      <a href="<?php echo esc_url($edit_url); ?>" class="inline-flex min-h-8 items-center gap-1.5 rounded-[var(--wpa-radius-control)] bg-[var(--wpa-surface-muted)] px-2.5 py-1.5 text-xs font-semibold text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2">
                        <i class="fa-solid fa-pen" aria-hidden="true"></i>
                        <span><?php esc_html_e('编辑', 'wp-ai-publish'); ?></span>
                      </a>
                      <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                        <button type="button" class="inline-flex min-h-8 w-8 items-center justify-center rounded-[var(--wpa-radius-control)] text-[var(--wpa-text-secondary)] hover:bg-[var(--wpa-surface-muted)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="menu" aria-label="<?php esc_attr_e('更多任务操作', 'wp-ai-publish'); ?>">
                          <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
                        </button>
                        <div x-show="open" x-cloak class="absolute right-0 z-30 mt-1 w-40 rounded-[var(--wpa-radius-inner)] bg-white p-1.5 shadow-[var(--wpa-shadow-md)]" role="menu">
                          <a href="<?php echo esc_url($copy_url); ?>" class="flex w-full items-center gap-2 rounded px-2.5 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" role="menuitem">
                            <i class="fa-solid fa-copy w-3.5" aria-hidden="true"></i><?php esc_html_e('复制任务', 'wp-ai-publish'); ?>
                          </a>
                          <?php if ($is_paused): ?>
                            <button type="button" class="wp-ai-toggle-pause-task flex w-full items-center gap-2 rounded px-2.5 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" data-id="<?php echo esc_attr($id); ?>" role="menuitem">
                              <i class="fa-solid fa-circle-play w-3.5" aria-hidden="true"></i><?php esc_html_e('恢复运行', 'wp-ai-publish'); ?>
                            </button>
                          <?php elseif ($is_ended): ?>
                            <span class="flex w-full items-center gap-2 rounded px-2.5 py-2 text-xs font-medium text-[var(--wpa-text-muted)]" aria-disabled="true">
                              <i class="fa-solid fa-circle-pause w-3.5" aria-hidden="true"></i><?php esc_html_e('任务已结束', 'wp-ai-publish'); ?>
                            </span>
                          <?php else: ?>
                            <button type="button" class="wp-ai-toggle-pause-task flex w-full items-center gap-2 rounded px-2.5 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" data-id="<?php echo esc_attr($id); ?>" role="menuitem">
                              <i class="fa-solid fa-circle-pause w-3.5" aria-hidden="true"></i><?php esc_html_e('暂停任务', 'wp-ai-publish'); ?>
                            </button>
                          <?php endif; ?>
                          <button type="button" class="wp-ai-delete-task flex w-full items-center gap-2 rounded px-2.5 py-2 text-left text-xs font-semibold text-[var(--wpa-error)] hover:bg-[var(--wpa-error-bg)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" data-id="<?php echo esc_attr($id); ?>" role="menuitem">
                            <i class="fa-solid fa-trash-can w-3.5" aria-hidden="true"></i><?php esc_html_e('删除任务', 'wp-ai-publish'); ?>
                          </button>
                        </div>
                      </div>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="space-y-3 p-3 md:hidden">
          <?php foreach ($tasks as $id => $task):
            $execution_mode = $task['publish_settings']['execution_mode'] ?? 'manual';
            $mode_text = $execution_mode === 'auto' ? __('自动模式', 'wp-ai-publish') : __('手动模式', 'wp-ai-publish');
            $schedule = $task['publish_settings']['schedule_type'] ?? 'daily';
            $schedule_text = $schedule === 'weekly' ? __('每周发布', 'wp-ai-publish') : ($schedule === 'monthly' ? __('每月发布', 'wp-ai-publish') : __('每日发布', 'wp-ai-publish'));
            $badge = wp_ai_get_task_status_badge($task);
            $is_paused = !empty($task['publish_settings']['paused']);
            $schedule_end = $task['publish_settings']['schedule_end'] ?? '';
            $is_ended = ($schedule_end !== '' && current_time('Y-m-d H:i') > $schedule_end);
            $edit_url = add_query_arg(['action' => 'edit', 'task_id' => $id], $page_url);
            $copy_url = add_query_arg(['action' => 'new', 'copy_id' => $id], $page_url);
            $results_url = admin_url('admin.php?page=wp-ai-publish-results&task_id=' . $id);
          ?>
            <div class="wpa-task-item rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-4">
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <div class="font-semibold text-[var(--wpa-text)]"><?php echo esc_html($task['name'] ?? $id); ?></div>
                  <div class="mt-1 text-xs text-[var(--wpa-text-muted)]"><?php echo esc_html($mode_text . ' · ' . $schedule_text); ?></div>
                </div>
                <span class="wpa-status-badge shrink-0 <?php echo esc_attr($badge['class']); ?>">
                  <i class="fa-solid <?php echo esc_attr($badge['icon']); ?>" aria-hidden="true"></i>
                  <span><?php echo esc_html(trim($badge['text'], '[]')); ?></span>
                </span>
              </div>
              <div class="mt-3 text-xs leading-5 text-[var(--wpa-text-secondary)]">
                <div><?php printf(esc_html__('模板：%s', 'wp-ai-publish'), esc_html($task['prompt_template_id'] ?? 'default')); ?></div>
              </div>
              <div class="mt-4 flex flex-wrap gap-2">
                <a href="<?php echo esc_url($results_url); ?>" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary)] px-3 py-2 text-sm font-semibold text-white focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2"><?php esc_html_e('查看结果', 'wp-ai-publish'); ?></a>
                <a href="<?php echo esc_url($edit_url); ?>" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-[var(--wpa-radius-control)] bg-white px-3 py-2 text-sm font-semibold text-[var(--wpa-text)] shadow-[var(--wpa-shadow-xs)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2"><?php esc_html_e('编辑', 'wp-ai-publish'); ?></a>
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                  <button type="button" class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-[var(--wpa-radius-control)] bg-white px-3 py-2 text-sm font-semibold text-[var(--wpa-text)] shadow-[var(--wpa-shadow-xs)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="menu" aria-label="<?php esc_attr_e('更多任务操作', 'wp-ai-publish'); ?>">
                    <i class="fa-solid fa-ellipsis" aria-hidden="true"></i>
                    <span><?php esc_html_e('更多', 'wp-ai-publish'); ?></span>
                  </button>
                  <div x-show="open" x-cloak class="absolute left-0 z-30 mt-1 w-40 rounded-[var(--wpa-radius-inner)] bg-white p-1.5 shadow-[var(--wpa-shadow-md)]" role="menu">
                    <a href="<?php echo esc_url($copy_url); ?>" class="flex w-full items-center gap-2 rounded px-2.5 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" role="menuitem">
                      <i class="fa-solid fa-copy w-3.5" aria-hidden="true"></i><?php esc_html_e('复制任务', 'wp-ai-publish'); ?>
                    </a>
                    <?php if ($is_paused): ?>
                      <button type="button" class="wp-ai-toggle-pause-task flex w-full items-center gap-2 rounded px-2.5 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" data-id="<?php echo esc_attr($id); ?>" role="menuitem">
                        <i class="fa-solid fa-circle-play w-3.5" aria-hidden="true"></i><?php esc_html_e('恢复运行', 'wp-ai-publish'); ?>
                      </button>
                    <?php elseif ($is_ended): ?>
                      <span class="flex w-full items-center gap-2 rounded px-2.5 py-2 text-xs font-medium text-[var(--wpa-text-muted)]" aria-disabled="true">
                        <i class="fa-solid fa-circle-pause w-3.5" aria-hidden="true"></i><?php esc_html_e('任务已结束', 'wp-ai-publish'); ?>
                      </span>
                    <?php else: ?>
                      <button type="button" class="wp-ai-toggle-pause-task flex w-full items-center gap-2 rounded px-2.5 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" data-id="<?php echo esc_attr($id); ?>" role="menuitem">
                        <i class="fa-solid fa-circle-pause w-3.5" aria-hidden="true"></i><?php esc_html_e('暂停任务', 'wp-ai-publish'); ?>
                      </button>
                    <?php endif; ?>
                    <button type="button" class="wp-ai-delete-task flex w-full items-center gap-2 rounded px-2.5 py-2 text-left text-xs font-semibold text-[var(--wpa-error)] hover:bg-[var(--wpa-error-bg)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" data-id="<?php echo esc_attr($id); ?>" role="menuitem">
                      <i class="fa-solid fa-trash-can w-3.5" aria-hidden="true"></i><?php esc_html_e('删除任务', 'wp-ai-publish'); ?>
                    </button>
                  </div>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php
}

/**
 * 渲染结果中心页面。
 */
function wp_ai_publish_results_page(): void
{
  if (!current_user_can('manage_options')) {
    return;
  }

  $config = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  $tasks  = $config['tasks'] ?? [];
  $current_task_id = isset($_GET['task_id']) ? sanitize_text_field(wp_unslash($_GET['task_id'])) : '';

  if (empty($current_task_id) && !empty($tasks)) {
    $current_task_id = array_key_first($tasks);
  }

  $current_task = $tasks[$current_task_id] ?? null;
  $has_task = !empty($current_task_id);
?>
  <div id="wp-ai-main" tabindex="-1" class="wrap wp-ai-admin">
    <a href="#wp-ai-main" class="wpa-skip-link"><?php esc_html_e('跳到主内容', 'wp-ai-publish'); ?></a>
    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
      <div>
        <h1 class="text-2xl font-semibold leading-8 text-[var(--wpa-text)]"><?php esc_html_e('生成结果与控制台', 'wp-ai-publish'); ?></h1>
        <p class="mt-1 max-w-3xl text-sm leading-6 text-[var(--wpa-text-secondary)]"><?php esc_html_e('选择任务并观察生成状态，在结果表中筛选、排序、批量处理或编辑条目。', 'wp-ai-publish'); ?></p>
      </div>
    </div>

    <?php settings_errors('wp_ai_publish_options'); ?>

    <div class="wpa-panel mt-5">
      <div class="flex flex-wrap items-end gap-3">
        <div class="min-w-[220px] flex-1">
          <label for="wp_ai_active_task_id" class="block text-sm font-semibold leading-5 text-[var(--wpa-text)]"><?php esc_html_e('当前活动任务', 'wp-ai-publish'); ?></label>
          <select id="wp_ai_active_task_id" class="mt-2 min-h-10 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm text-[var(--wpa-text)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1">
            <option value=""><?php esc_html_e('-- 请选择一个任务 --', 'wp-ai-publish'); ?></option>
            <?php foreach ($tasks as $id => $task): ?>
              <option value="<?php echo esc_attr($id); ?>" <?php selected($id, $current_task_id); ?>>
                <?php echo esc_html($task['name'] ?? $id); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>

      <div id="wp_ai_task_controls" class="mt-4 flex flex-wrap items-end gap-3 <?php echo $has_task ? '' : 'hidden'; ?>">
        <div class="w-full sm:w-36">
          <label for="generation_count" class="block text-sm font-semibold leading-5 text-[var(--wpa-text)]"><?php esc_html_e('单次生成数量', 'wp-ai-publish'); ?></label>
          <input type="number" id="generation_count" value="<?php echo esc_attr($current_task['ai_settings']['generation_count'] ?? 10); ?>" min="1" max="100" class="mt-2 min-h-10 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1" />
        </div>
        <div class="flex flex-wrap gap-2">
          <button type="button" id="wp_ai_generate_start" class="button button-primary"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i><?php esc_html_e('立即生成标题摘要', 'wp-ai-publish'); ?></button>
          <button type="button" id="wp_ai_publish_start" class="button button-primary"><i class="fa-solid fa-file-circle-plus" aria-hidden="true"></i><?php esc_html_e('立即生成文章内容', 'wp-ai-publish'); ?></button>
          <button type="button" id="wp_ai_task_stop" class="button"><i class="fa-solid fa-stop" aria-hidden="true"></i><?php esc_html_e('停止运行', 'wp-ai-publish'); ?></button>
        </div>
        <div class="flex min-h-10 items-center gap-2 text-sm text-[var(--wpa-text-secondary)]">
          <i class="fa-solid fa-circle-info text-[var(--wpa-text-muted)]" aria-hidden="true"></i>
          <span id="wp_ai_task_status_msg"><?php esc_html_e('空闲', 'wp-ai-publish'); ?></span>
        </div>
      </div>

      <div id="wp_ai_progress_wrap" class="wp-ai-progress-wrap hidden">
        <div id="wp_ai_main_progress" class="wp-ai-progress-bar"></div>
      </div>
    </div>

    <div id="wp_ai_results_container" class="mt-5 space-y-5 <?php echo $has_task ? '' : 'hidden'; ?>">
      <div class="wpa-panel">
        <div class="flex flex-wrap items-end gap-3">
          <div class="w-full sm:w-44">
            <label for="wp_ai_filter_category" class="block text-xs font-semibold text-[var(--wpa-text-secondary)]"><?php esc_html_e('分类筛选', 'wp-ai-publish'); ?></label>
            <select id="wp_ai_filter_category" class="mt-1.5 min-h-9 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-2.5 py-1.5 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1">
              <option value=""><?php esc_html_e('所有分类', 'wp-ai-publish'); ?></option>
              <?php if ($current_task && !empty($current_task['categories'])): ?>
                <?php foreach ($current_task['categories'] as $cat_name => $cat_info): ?>
                  <option value="<?php echo esc_attr($cat_name); ?>"><?php echo esc_html($cat_name); ?></option>
                <?php endforeach; ?>
              <?php endif; ?>
            </select>
          </div>
          <div class="w-full sm:w-40">
            <label for="wp_ai_filter_status" class="block text-xs font-semibold text-[var(--wpa-text-secondary)]"><?php esc_html_e('发布状态', 'wp-ai-publish'); ?></label>
            <select id="wp_ai_filter_status" class="mt-1.5 min-h-9 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-2.5 py-1.5 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1">
              <option value=""><?php esc_html_e('所有状态', 'wp-ai-publish'); ?></option>
              <option value="0"><?php esc_html_e('未发布', 'wp-ai-publish'); ?></option>
              <option value="1"><?php esc_html_e('已发布', 'wp-ai-publish'); ?></option>
            </select>
          </div>
          <button type="button" id="wp_ai_do_filter" class="button button-primary"><i class="fa-solid fa-filter" aria-hidden="true"></i><?php esc_html_e('筛选', 'wp-ai-publish'); ?></button>
          <button type="button" id="wp_ai_reset_filter" class="button"><?php esc_html_e('重置筛选', 'wp-ai-publish'); ?></button>
          <div class="w-full sm:w-48">
            <label for="wp_ai_sort_by" class="block text-xs font-semibold text-[var(--wpa-text-secondary)]"><?php esc_html_e('排序字段', 'wp-ai-publish'); ?></label>
            <select id="wp_ai_sort_by" class="mt-1.5 min-h-9 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-2.5 py-1.5 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1">
              <option value="created_at"><?php esc_html_e('生成标题时间', 'wp-ai-publish'); ?></option>
              <option value="article_generated_at"><?php esc_html_e('生成正文时间', 'wp-ai-publish'); ?></option>
              <option value="published_time"><?php esc_html_e('发布时间', 'wp-ai-publish'); ?></option>
            </select>
          </div>
          <div class="w-full sm:w-28">
            <label for="wp_ai_sort_order" class="block text-xs font-semibold text-[var(--wpa-text-secondary)]"><?php esc_html_e('排序方向', 'wp-ai-publish'); ?></label>
            <select id="wp_ai_sort_order" class="mt-1.5 min-h-9 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-2.5 py-1.5 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1">
              <option value="DESC"><?php esc_html_e('降序', 'wp-ai-publish'); ?></option>
              <option value="ASC"><?php esc_html_e('升序', 'wp-ai-publish'); ?></option>
            </select>
          </div>
        </div>

        <div class="mt-4 flex flex-wrap items-end gap-3">
          <div class="flex flex-wrap items-center gap-2">
            <select id="wp_ai_bulk_action" class="min-h-9 rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-2.5 py-1.5 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1">
              <option value="-1"><?php esc_html_e('批量操作', 'wp-ai-publish'); ?></option>
              <option value="delete"><?php esc_html_e('删除所选', 'wp-ai-publish'); ?></option>
            </select>
            <button type="button" id="wp_ai_do_bulk_action" class="button action"><?php esc_html_e('应用', 'wp-ai-publish'); ?></button>
          </div>
          <div class="flex items-center gap-2">
            <label for="wp_ai_per_page" class="text-xs font-semibold text-[var(--wpa-text-secondary)]"><?php esc_html_e('每页数量', 'wp-ai-publish'); ?></label>
            <select id="wp_ai_per_page" class="min-h-9 rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-2.5 py-1.5 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1">
              <option value="20">20</option>
              <option value="50">50</option>
              <option value="100">100</option>
            </select>
          </div>
          <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
            <button type="button" class="button" @click="open = !open" :aria-expanded="open.toString()">
              <i class="fa-solid fa-table-columns" aria-hidden="true"></i><?php esc_html_e('列显示', 'wp-ai-publish'); ?>
            </button>
            <div x-show="open" x-cloak class="absolute left-0 z-30 mt-1 w-48 rounded-[var(--wpa-radius-inner)] bg-white p-2 shadow-[var(--wpa-shadow-md)]">
              <div class="px-2 py-1 text-xs font-semibold text-[var(--wpa-text-muted)]"><?php esc_html_e('点击切换列', 'wp-ai-publish'); ?></div>
              <button type="button" class="flex w-full items-center gap-2 rounded px-2 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" @click="window.wpAiResultsUi && window.wpAiResultsUi.toggleColumn('summary')"><?php esc_html_e('摘要', 'wp-ai-publish'); ?></button>
              <button type="button" class="flex w-full items-center gap-2 rounded px-2 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" @click="window.wpAiResultsUi && window.wpAiResultsUi.toggleColumn('created_at')"><?php esc_html_e('生成标题时间', 'wp-ai-publish'); ?></button>
              <button type="button" class="flex w-full items-center gap-2 rounded px-2 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" @click="window.wpAiResultsUi && window.wpAiResultsUi.toggleColumn('article_generated_at')"><?php esc_html_e('生成正文时间', 'wp-ai-publish'); ?></button>
              <button type="button" class="flex w-full items-center gap-2 rounded px-2 py-2 text-left text-xs font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" @click="window.wpAiResultsUi && window.wpAiResultsUi.toggleColumn('published_time')"><?php esc_html_e('发布时间', 'wp-ai-publish'); ?></button>
            </div>
          </div>
          <span class="ml-auto text-xs font-semibold tabular-nums text-[var(--wpa-text-muted)]" id="wp_ai_total_items">0 <?php esc_html_e('个项目', 'wp-ai-publish'); ?></span>
        </div>
      </div>

      <div class="wpa-panel">
        <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 class="text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('结果列表', 'wp-ai-publish'); ?></h2>
            <p class="text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('可勾选条目进行批量处理，或编辑单条内容；筛选、排序与分页会应用当前任务的数据。', 'wp-ai-publish'); ?></p>
          </div>
        </div>
        <div id="wp_ai_generated_table" class="wpa-results-table"></div>
      </div>

      <div class="flex flex-col gap-3 rounded-[var(--wpa-radius-surface)] bg-white p-4 shadow-[var(--wpa-shadow-sm)] sm:flex-row sm:items-center sm:justify-between">
        <div class="text-xs text-[var(--wpa-text-muted)]"><?php esc_html_e('支持勾选批量删除、列显示切换与单条编辑；更改筛选或排序后会重新加载当前任务的结果。', 'wp-ai-publish'); ?></div>
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" class="button button-small wp-ai-page-btn" id="wp_ai_prev_page" aria-label="<?php esc_attr_e('上一页', 'wp-ai-publish'); ?>">&lsaquo;</button>
          <button type="button" class="button button-small wp-ai-page-btn" id="wp_ai_first_page" data-page="1" aria-label="<?php esc_attr_e('首页', 'wp-ai-publish'); ?>">&laquo;</button>
          <span class="inline-flex items-center gap-1 text-xs text-[var(--wpa-text-secondary)]">
            <input class="min-h-8 w-12 rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-2 py-1 text-center text-sm tabular-nums" id="wp_ai_current_page" type="text" value="1" size="2" aria-label="<?php esc_attr_e('当前页', 'wp-ai-publish'); ?>" />
            <span><?php esc_html_e('of', 'wp-ai-publish'); ?></span>
            <span class="total-pages tabular-nums" id="wp_ai_total_pages">1</span>
          </span>
          <button type="button" class="button button-small wp-ai-page-btn" id="wp_ai_next_page" aria-label="<?php esc_attr_e('下一页', 'wp-ai-publish'); ?>">&rsaquo;</button>
          <button type="button" class="button button-small wp-ai-page-btn" id="wp_ai_last_page" aria-label="<?php esc_attr_e('末页', 'wp-ai-publish'); ?>">&raquo;</button>
        </div>
      </div>
    </div>

    <div id="wp_ai_entry_editor" class="fixed inset-0 z-[70] hidden" role="dialog" aria-modal="true" aria-labelledby="wp_ai_entry_editor_title">
      <div class="absolute inset-0 bg-[var(--wpa-overlay)]" id="wp_ai_entry_editor_overlay"></div>
      <aside class="absolute inset-y-0 right-0 flex w-full max-w-lg flex-col bg-white shadow-[var(--wpa-shadow-md)]">
        <div class="flex items-start justify-between gap-3 p-5">
          <div>
            <h2 id="wp_ai_entry_editor_title" class="text-xl font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('编辑生成结果', 'wp-ai-publish'); ?></h2>
            <p class="mt-1 text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('修改标题、摘要和分类后保存；不会改变现有任务逻辑。', 'wp-ai-publish'); ?></p>
          </div>
          <button type="button" id="wp_ai_entry_editor_close" class="inline-flex h-9 w-9 items-center justify-center rounded-[var(--wpa-radius-control)] text-[var(--wpa-text-secondary)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)]" aria-label="<?php esc_attr_e('关闭编辑抽屉', 'wp-ai-publish'); ?>"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="flex-1 space-y-4 overflow-y-auto px-5 pb-5">
          <input type="hidden" id="wp_ai_edit_entry_id" value="" />
          <div>
            <label for="wp_ai_edit_title" class="block text-sm font-semibold text-[var(--wpa-text)]"><?php esc_html_e('标题', 'wp-ai-publish'); ?></label>
            <input type="text" id="wp_ai_edit_title" class="mt-2 min-h-10 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1" />
          </div>
          <div>
            <label for="wp_ai_edit_summary" class="block text-sm font-semibold text-[var(--wpa-text)]"><?php esc_html_e('摘要', 'wp-ai-publish'); ?></label>
            <textarea id="wp_ai_edit_summary" rows="5" class="mt-2 w-full resize-y rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm leading-6 focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1"></textarea>
          </div>
          <div>
            <label for="wp_ai_edit_category" class="block text-sm font-semibold text-[var(--wpa-text)]"><?php esc_html_e('分类', 'wp-ai-publish'); ?></label>
            <select id="wp_ai_edit_category" class="mt-2 min-h-10 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1">
              <option value=""><?php esc_html_e('(未分配)', 'wp-ai-publish'); ?></option>
            </select>
          </div>
          <div class="wpa-panel-muted text-xs leading-5 text-[var(--wpa-text-secondary)]">
            <?php esc_html_e('修改后保存即可更新当前条目；其他任务和设置不会受到影响。', 'wp-ai-publish'); ?>
          </div>
        </div>
        <div class="flex flex-col-reverse gap-2 bg-[var(--wpa-surface-muted)] p-4 sm:flex-row sm:justify-end">
          <button type="button" id="wp_ai_edit_cancel" class="button"><?php esc_html_e('取消', 'wp-ai-publish'); ?></button>
          <button type="button" id="wp_ai_edit_save" class="button button-primary"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i><?php esc_html_e('保存修改', 'wp-ai-publish'); ?></button>
        </div>
      </aside>
    </div>
  </div>
<?php
}

/**
 * 使用教程页面投影。
 */
function wp_ai_publish_tutorial_page(): void
{
  $api_url = admin_url('admin.php?page=wp-ai-publish-api');
  $prompt_url = admin_url('admin.php?page=wp-ai-publish-prompt');
  $tasks_url = admin_url('admin.php?page=wp-ai-publish');
  $results_url = admin_url('admin.php?page=wp-ai-publish-results');
?>
  <div id="wp-ai-main" tabindex="-1" class="wrap wp-ai-admin">
    <a href="#wp-ai-main" class="wpa-skip-link"><?php esc_html_e('跳到主内容', 'wp-ai-publish'); ?></a>
    <div class="mx-auto max-w-6xl space-y-5">
      <div>
        <h1 class="text-2xl font-semibold leading-8 text-[var(--wpa-text)]"><?php esc_html_e('WordPress AI 使用教程', 'wp-ai-publish'); ?></h1>
        <p class="mt-1 text-sm leading-6 text-[var(--wpa-text-secondary)]"><?php esc_html_e('快速了解后台配置步骤、宏变量和技术支持。', 'wp-ai-publish'); ?></p>
      </div>

      <div class="grid gap-5 lg:grid-cols-12">
        <aside class="lg:col-span-3">
          <div class="wpa-panel lg:sticky lg:top-8">
            <div class="text-xs font-semibold uppercase tracking-wide text-[var(--wpa-text-muted)]"><?php esc_html_e('本页目录', 'wp-ai-publish'); ?></div>
            <nav class="mt-3 space-y-1" aria-label="<?php esc_attr_e('教程页内目录', 'wp-ai-publish'); ?>">
              <a href="#tutorial-quickstart" class="flex items-center gap-2 rounded-[var(--wpa-radius-control)] px-3 py-2.5 text-sm font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2"><i class="fa-solid fa-rocket w-4 text-[var(--wpa-primary)]" aria-hidden="true"></i><?php esc_html_e('快速开始', 'wp-ai-publish'); ?></a>
              <a href="#tutorial-macros" class="flex items-center gap-2 rounded-[var(--wpa-radius-control)] px-3 py-2.5 text-sm font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2"><i class="fa-solid fa-code w-4 text-[var(--wpa-primary)]" aria-hidden="true"></i><?php esc_html_e('宏变量说明', 'wp-ai-publish'); ?></a>
              <a href="#tutorial-support" class="flex items-center gap-2 rounded-[var(--wpa-radius-control)] px-3 py-2.5 text-sm font-medium text-[var(--wpa-text)] hover:bg-[var(--wpa-surface-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2"><i class="fa-solid fa-headset w-4 text-[var(--wpa-primary)]" aria-hidden="true"></i><?php esc_html_e('技术支持', 'wp-ai-publish'); ?></a>
            </nav>
          </div>
        </aside>

        <div class="space-y-5 lg:col-span-9">
          <section id="tutorial-quickstart" class="wpa-panel">
            <div class="flex items-center gap-3">
              <span class="flex h-9 w-9 items-center justify-center rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary-tint)] text-[var(--wpa-primary)]"><i class="fa-solid fa-rocket" aria-hidden="true"></i></span>
              <div>
                <h2 class="text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('快速开始引导', 'wp-ai-publish'); ?></h2>
                <p class="text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('按顺序完成四项配置即可开始使用。', 'wp-ai-publish'); ?></p>
              </div>
            </div>
            <ol class="mt-5 space-y-3">
              <li class="flex flex-col gap-3 rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--wpa-primary)] text-xs font-semibold text-white">1</span><div><div class="text-sm font-semibold text-[var(--wpa-text)]"><?php esc_html_e('配置 API', 'wp-ai-publish'); ?></div><div class="text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('填写 API Key、接口地址和模型。', 'wp-ai-publish'); ?></div></div></div>
                <a href="<?php echo esc_url($api_url); ?>" class="button button-small"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i><?php esc_html_e('去配置', 'wp-ai-publish'); ?></a>
              </li>
              <li class="flex flex-col gap-3 rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--wpa-primary)] text-xs font-semibold text-white">2</span><div><div class="text-sm font-semibold text-[var(--wpa-text)]"><?php esc_html_e('创建指令模板', 'wp-ai-publish'); ?></div><div class="text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('定义网站定位、标题摘要要求与 GEO 规则。', 'wp-ai-publish'); ?></div></div></div>
                <a href="<?php echo esc_url($prompt_url); ?>" class="button button-small"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i><?php esc_html_e('去管理', 'wp-ai-publish'); ?></a>
              </li>
              <li class="flex flex-col gap-3 rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--wpa-primary)] text-xs font-semibold text-white">3</span><div><div class="text-sm font-semibold text-[var(--wpa-text)]"><?php esc_html_e('建立任务', 'wp-ai-publish'); ?></div><div class="text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('选择分类、关键词、生成数量和发布频率。', 'wp-ai-publish'); ?></div></div></div>
                <a href="<?php echo esc_url($tasks_url); ?>" class="button button-small"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i><?php esc_html_e('去管理', 'wp-ai-publish'); ?></a>
              </li>
              <li class="flex flex-col gap-3 rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-start gap-3"><span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--wpa-primary)] text-xs font-semibold text-white">4</span><div><div class="text-sm font-semibold text-[var(--wpa-text)]"><?php esc_html_e('生成内容', 'wp-ai-publish'); ?></div><div class="text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('在结果页触发标题摘要与文章内容生成。', 'wp-ai-publish'); ?></div></div></div>
                <a href="<?php echo esc_url($results_url); ?>" class="button button-small"><i class="fa-solid fa-arrow-right" aria-hidden="true"></i><?php esc_html_e('去查看', 'wp-ai-publish'); ?></a>
              </li>
            </ol>
          </section>

          <section id="tutorial-macros" class="wpa-panel">
            <div class="flex items-center gap-3">
              <span class="flex h-9 w-9 items-center justify-center rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary-tint)] text-[var(--wpa-primary)]"><i class="fa-solid fa-code" aria-hidden="true"></i></span>
              <div>
                <h2 class="text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('宏变量说明', 'wp-ai-publish'); ?></h2>
                <p class="text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('在撰写指令模板时，可以使用以下变量。', 'wp-ai-publish'); ?></p>
              </div>
            </div>
            <div class="mt-5 space-y-3">
              <div class="flex flex-col gap-2 rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-4 sm:flex-row sm:items-center sm:gap-4">
                <code class="rounded bg-white px-2 py-1 font-mono text-xs font-semibold text-[var(--wpa-primary)]">{category}</code>
                <span class="text-sm text-[var(--wpa-text-secondary)]"><?php esc_html_e('当前生成的分类名称。', 'wp-ai-publish'); ?></span>
              </div>
              <div class="flex flex-col gap-2 rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-4 sm:flex-row sm:items-center sm:gap-4">
                <code class="rounded bg-white px-2 py-1 font-mono text-xs font-semibold text-[var(--wpa-primary)]">{keywords}</code>
                <span class="text-sm text-[var(--wpa-text-secondary)]"><?php esc_html_e('随机选取的分类关键词。', 'wp-ai-publish'); ?></span>
              </div>
              <div class="flex flex-col gap-2 rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-4 sm:flex-row sm:items-center sm:gap-4">
                <code class="rounded bg-white px-2 py-1 font-mono text-xs font-semibold text-[var(--wpa-primary)]">{site_intro}</code>
                <span class="text-sm text-[var(--wpa-text-secondary)]"><?php esc_html_e('模板中的网站介绍内容。', 'wp-ai-publish'); ?></span>
              </div>
            </div>
          </section>

          <section id="tutorial-support" class="wpa-panel">
            <div class="flex items-center gap-3">
              <span class="flex h-9 w-9 items-center justify-center rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary-tint)] text-[var(--wpa-primary)]"><i class="fa-solid fa-headset" aria-hidden="true"></i></span>
              <div>
                <h2 class="text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('技术支持', 'wp-ai-publish'); ?></h2>
                <p class="text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('用于技术问题、建议和使用咨询。', 'wp-ai-publish'); ?></p>
              </div>
            </div>
            <div class="mt-5 flex flex-wrap gap-3">
              <span class="inline-flex items-center gap-2 rounded-full bg-[var(--wpa-surface-muted)] px-3 py-2 text-sm text-[var(--wpa-text)]"><i class="fa-brands fa-weixin text-[var(--wpa-success)]" aria-hidden="true"></i><?php esc_html_e('微信：xulongzhuiyi', 'wp-ai-publish'); ?></span>
              <span class="inline-flex items-center gap-2 rounded-full bg-[var(--wpa-surface-muted)] px-3 py-2 text-sm text-[var(--wpa-text)]"><i class="fa-brands fa-qq text-[var(--wpa-info)]" aria-hidden="true"></i><?php esc_html_e('QQ：289170334', 'wp-ai-publish'); ?></span>
            </div>
          </section>
        </div>
      </div>
    </div>
  </div>
<?php
}

/**
 * 渲染任务编辑/新建表单。
 */
function wp_ai_publish_render_task_form(array $tasks, string $task_id, string $mode, array $config): void
{
  $is_new = ($mode === 'new');
  if ($is_new) {
    $copy_id = isset($_GET['copy_id']) ? sanitize_text_field($_GET['copy_id']) : '';
    $current_id = 'task_' . preg_replace('/[^0-9]/', '', (string)current_time('timestamp'));

    if (!empty($copy_id) && isset($tasks[$copy_id])) {
      $task = $tasks[$copy_id];
      $task['id'] = $current_id;
      $task['name'] .= ' ' . __('(复制)', 'wp-ai-publish');
    } else {
      $task = [
        'id' => $current_id,
        'name' => '',
        'prompt_template_id' => 'default',
        'categories' => [],
        'publish_settings' => [
          'execution_mode'     => 'auto',
          'schedule_type'      => 'daily',
          'schedule_days'      => [],
          'schedule_time'      => '10:00',
          'daily_post_times'   => ['10:00', '15:00', '20:00'],
          'featured_image_ids' => [],
          'article_max_tokens' => 2500,
          'article_temperature' => 0.7,
          'paused'             => false,
          'schedule_start'     => '',
          'schedule_end'       => '',
        ],
        'ai_settings' => [
          'generation_count'   => 10,
          'language'           => function_exists('wp_ai_publish_get_site_language') ? wp_ai_publish_get_site_language() : '中文(简体)',
        ]
      ];
    }
  } else {
    $current_id = $task_id;
    $task = $tasks[$task_id] ?? null;
    if (!$task) {
      echo '<div class="notice notice-error"><p>' . esc_html__('错误：找不到任务。', 'wp-ai-publish') . '</p></div>';
      return;
    }
  }

  // 解析存储的生效时间（YYYY-MM-DD HH:MM → 日期 + 时间）
  $schedule_start     = $task['publish_settings']['schedule_start'] ?? '';
  $schedule_end       = $task['publish_settings']['schedule_end'] ?? '';
  $schedule_start_date = '';
  $schedule_start_time = '';
  $schedule_end_date   = '';
  $schedule_end_time   = '';
  if ($schedule_start && preg_match('/^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2})$/', $schedule_start, $m)) {
    $schedule_start_date = $m[1];
    $schedule_start_time = $m[2];
  }
  if ($schedule_end && preg_match('/^(\d{4}-\d{2}-\d{2})\s+(\d{2}:\d{2})$/', $schedule_end, $m)) {
    $schedule_end_date = $m[1];
    $schedule_end_time = $m[2];
  }

  $back_url = admin_url('admin.php?page=wp-ai-publish');
?>
  <div id="wp-ai-main" tabindex="-1" class="wrap wp-ai-admin">
    <a href="#wp-ai-main" class="wpa-skip-link"><?php esc_html_e('跳到主内容', 'wp-ai-publish'); ?></a>
    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
      <div>
        <a href="<?php echo esc_url($back_url); ?>" class="inline-flex min-h-8 items-center gap-1.5 rounded-[var(--wpa-radius-control)] px-2 py-1 text-sm font-medium text-[var(--wpa-primary)] hover:bg-[var(--wpa-primary-tint)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2">
          <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
          <span><?php esc_html_e('返回列表', 'wp-ai-publish'); ?></span>
        </a>
        <h1 class="mt-2 text-2xl font-semibold leading-8 text-[var(--wpa-text)]">
          <?php echo $is_new ? esc_html__('添加新任务', 'wp-ai-publish') : esc_html__('编辑任务', 'wp-ai-publish'); ?>
        </h1>
        <p class="mt-1 max-w-3xl text-sm leading-6 text-[var(--wpa-text-secondary)]"><?php esc_html_e('按分区维护任务的基本信息、分类选题、发布计划和生成策略。', 'wp-ai-publish'); ?></p>
      </div>
    </div>

    <?php settings_errors('wp_ai_publish_options'); ?>

    <form method="post" action="options.php" x-data="{ scheduleType: '<?php echo esc_js($task['publish_settings']['schedule_type'] ?? 'daily'); ?>' }">
      <?php settings_fields('wp_ai_publish_options'); ?>
      <input type="hidden" name="wp_ai_submit_section" value="tasks" />
      <?php if ($is_new): ?>
        <input type="hidden" name="_wp_http_referer" value="<?php echo esc_url($back_url); ?>" />
      <?php endif; ?>
      <input type="hidden" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][id]" value="<?php echo esc_attr($current_id); ?>" />

      <?php
      // 保持其他任务不丢失
      foreach ($tasks as $o_id => $o_task) {
        if ($o_id === $current_id) continue;
        wp_ai_render_hidden_task_fields($o_id, $o_task);
      }
      ?>

      <div class="wpa-panel mt-5">
        <nav class="mb-6 flex flex-wrap gap-2" aria-label="<?php esc_attr_e('任务表单章节', 'wp-ai-publish'); ?>">
          <a href="#task-basic" class="wpa-chip"><?php esc_html_e('基本信息', 'wp-ai-publish'); ?></a>
          <a href="#task-categories" class="wpa-chip"><?php esc_html_e('分类与选题', 'wp-ai-publish'); ?></a>
          <a href="#task-schedule" class="wpa-chip"><?php esc_html_e('发布计划', 'wp-ai-publish'); ?></a>
          <a href="#task-generation" class="wpa-chip"><?php esc_html_e('生成策略', 'wp-ai-publish'); ?></a>
          <a href="#task-images" class="wpa-chip"><?php esc_html_e('特色图片与高级设置', 'wp-ai-publish'); ?></a>
        </nav>
        <h2 id="task-basic" class="mb-4 text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('基本信息', 'wp-ai-publish'); ?></h2>
        <table class="form-table">
          <tr>
            <th><label for="task_name"><?php esc_html_e('任务名称', 'wp-ai-publish'); ?></label></th>
            <td>
              <input type="text" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][name]"
                id="task_name" value="<?php echo esc_attr($task['name'] ?? ''); ?>" class="regular-text" required />
            </td>
          </tr>
          <tr>
            <th><label for="prompt_template_id"><?php esc_html_e('关联指令模板', 'wp-ai-publish'); ?></label></th>
            <td>
              <select name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][prompt_template_id]" id="prompt_template_id">
                <?php foreach ($config['prompt_templates'] as $tpl_id => $tpl_data): ?>
                  <option value="<?php echo esc_attr($tpl_id); ?>" <?php selected($task['prompt_template_id'] ?? 'default', $tpl_id); ?>>
                    <?php echo esc_html($tpl_data['name'] ?? $tpl_id); ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </td>
          </tr>
        </table>

        <h2 id="task-categories" class="mb-4 mt-8 text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('分类配置', 'wp-ai-publish'); ?></h2>
        <div class="wpa-panel-muted mb-4 text-sm text-[var(--wpa-text-secondary)]">
          <?php esc_html_e('请添加此任务需要生成的分类和关键词。', 'wp-ai-publish'); ?>
        </div>
        <table class="wp-list-table widefat striped" id="wp-ai-categories-table">
          <thead>
            <tr>
              <th><?php esc_html_e('分类名称', 'wp-ai-publish'); ?></th>
              <th><?php esc_html_e('权重', 'wp-ai-publish'); ?></th>
              <th><?php esc_html_e('关键词', 'wp-ai-publish'); ?></th>
              <th><?php esc_html_e('操作', 'wp-ai-publish'); ?></th>
            </tr>
          </thead>
          <tbody>
            <?php
            $cat_info = $task['categories'] ?? [];
            foreach ($cat_info as $name => $entry) :
              $w = $entry['weight'] ?? 1;
              $k = isset($entry['keywords']) ? (is_array($entry['keywords']) ? implode("\n", $entry['keywords']) : $entry['keywords']) : $name;
              $cid = $entry['id'] ?? 0;
            ?>
              <tr data-name="<?php echo esc_attr($name); ?>">
                <td>
                  <?php echo esc_html($name); ?>
                  <input type="hidden" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][categories][<?php echo esc_attr($name); ?>][id]" value="<?php echo esc_attr($cid); ?>">
                </td>
                <td><input type="number" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][categories][<?php echo esc_attr($name); ?>][weight]" value="<?php echo esc_attr($w); ?>" class="small-text"></td>
                <td>
                  <textarea
                    name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][categories][<?php echo esc_attr($name); ?>][keywords]"
                    class="large-text"
                    rows="5"><?php echo esc_textarea($k); ?></textarea>
                  <p class="description"><?php esc_html_e('支持输入更长内容，可使用逗号或换行分隔多个关键词。', 'wp-ai-publish'); ?></p>
                </td>
                <td><button type="button" class="button wp-ai-remove-cat"><?php esc_html_e('删除', 'wp-ai-publish'); ?></button></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <div class="mt-4 flex flex-wrap items-center gap-2">
          <select id="wp-ai-add-cat-select" class="min-h-9 rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-2.5 py-1.5 text-sm text-[var(--wpa-text)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1">
            <option value=""><?php esc_html_e('--选择分类--', 'wp-ai-publish'); ?></option>
          </select>
          <button type="button" class="button" id="wp-ai-add-cat-button"><?php esc_html_e('添加分类', 'wp-ai-publish'); ?></button>
          <input type="hidden" id="wp_ai_current_task_prefix" value="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][categories]" />
        </div>

        <h2 id="task-schedule" class="mb-4 mt-8 text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('发布计划', 'wp-ai-publish'); ?></h2>
        <table class="form-table">
          <tr>
            <th><?php esc_html_e('执行模式', 'wp-ai-publish'); ?></th>
            <td>
              <fieldset>
                <label>
                  <input type="radio" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][execution_mode]" value="manual" <?php checked($task['publish_settings']['execution_mode'] ?? 'manual', 'manual'); ?> />
                  <?php esc_html_e('手动模式', 'wp-ai-publish'); ?>
                </label>
                <label>
                  <input type="radio" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][execution_mode]" value="auto" <?php checked($task['publish_settings']['execution_mode'] ?? 'manual', 'auto'); ?> />
                  <?php esc_html_e('自动模式', 'wp-ai-publish'); ?>
                </label>
              </fieldset>
              <p class="description"><?php esc_html_e('手动模式保留“立即生成标题摘要”和“立即生成文章内容”按钮；自动模式会按下方发布频率在后台生成标题摘要并继续生成文章。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label for="schedule_type"><?php esc_html_e('发布频率', 'wp-ai-publish'); ?></label></th>
            <td>
              <select name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][schedule_type]" id="schedule_type" class="wp-ai-schedule-toggle" x-model="scheduleType">
                <option value="daily" <?php selected($task['publish_settings']['schedule_type'] ?? '', 'daily'); ?>><?php esc_html_e('每日执行', 'wp-ai-publish'); ?></option>
                <option value="weekly" <?php selected($task['publish_settings']['schedule_type'] ?? '', 'weekly'); ?>><?php esc_html_e('每周执行', 'wp-ai-publish'); ?></option>
                <option value="monthly" <?php selected($task['publish_settings']['schedule_type'] ?? '', 'monthly'); ?>><?php esc_html_e('每月执行', 'wp-ai-publish'); ?></option>
              </select>
            </td>
          </tr>

          <tr class="schedule-field daily-field" x-show="scheduleType === 'daily'" <?php if (($task['publish_settings']['schedule_type'] ?? 'daily') !== 'daily') echo 'x-cloak'; ?>>
            <th><?php esc_html_e('每日发布时间 (多点)', 'wp-ai-publish'); ?></th>
            <td>
              <div id="daily-post-times-container">
                <?php
                $daily_times = $task['publish_settings']['daily_post_times'] ?? ['10:00', '15:00', '20:00'];
                if (empty($daily_times)) $daily_times = ['10:00'];
                foreach ($daily_times as $dt):
                ?>
                  <div class="daily-time-row mb-2 flex flex-wrap items-center gap-2">
                    <input type="time" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][daily_post_times][]" value="<?php echo esc_attr($dt); ?>" class="daily-time-input w-auto min-w-[140px]" />
                    <button type="button" class="button button-small wp-ai-remove-time wpa-danger-button"><?php esc_html_e('移除', 'wp-ai-publish'); ?></button>
                  </div>
                <?php endforeach; ?>
              </div>
              <button type="button" class="button" id="wp-ai-add-time"><i class="fa-solid fa-plus" aria-hidden="true"></i><?php esc_html_e('添加发布时间', 'wp-ai-publish'); ?></button>
              <p class="description"><?php esc_html_e('点击"添加发布时间"增加时间槽，点击"移除"删除不需要的时间。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>

          <tr class="schedule-field weekly-field" x-show="scheduleType === 'weekly'" <?php if (($task['publish_settings']['schedule_type'] ?? '') !== 'weekly') echo 'x-cloak'; ?>>
            <th><?php esc_html_e('每周执行日期', 'wp-ai-publish'); ?></th>
            <td>
              <?php
              $days = [
                'mon' => __('周一', 'wp-ai-publish'),
                'tue' => __('周二', 'wp-ai-publish'),
                'wed' => __('周三', 'wp-ai-publish'),
                'thu' => __('周四', 'wp-ai-publish'),
                'fri' => __('周五', 'wp-ai-publish'),
                'sat' => __('周六', 'wp-ai-publish'),
                'sun' => __('周日', 'wp-ai-publish'),
              ];
              $checked_days = $task['publish_settings']['schedule_days'] ?? [];
              foreach ($days as $key => $label): ?>
                <label class="mr-2">
                  <input type="checkbox" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][schedule_days][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $checked_days)); ?> />
                  <?php echo esc_html($label); ?>
                </label>
              <?php endforeach; ?>
            </td>
          </tr>

          <tr class="schedule-field monthly-field" x-show="scheduleType === 'monthly'" <?php if (($task['publish_settings']['schedule_type'] ?? '') !== 'monthly') echo 'x-cloak'; ?>>
            <th><label for="monthly_day"><?php esc_html_e('每月执行日期', 'wp-ai-publish'); ?></label></th>
            <td>
              <select name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][schedule_days][]" id="monthly_day">
                <?php for ($i = 1; $i <= 31; $i++): ?>
                  <option value="<?php echo $i; ?>" <?php selected(in_array((string)$i, $task['publish_settings']['schedule_days'] ?? [])); ?>>
                    <?php printf(esc_html__('%d 号', 'wp-ai-publish'), $i); ?>
                  </option>
                <?php endfor; ?>
              </select>
            </td>
          </tr>

          <tr class="schedule-field weekly-field monthly-field" x-show="scheduleType !== 'daily'" <?php if (($task['publish_settings']['schedule_type'] ?? 'daily') === 'daily') echo 'x-cloak'; ?>>
            <th><label for="schedule_time"><?php esc_html_e('执行时间点', 'wp-ai-publish'); ?></label></th>
            <td>
              <input type="time" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][schedule_time]" id="schedule_time" value="<?php echo esc_attr($task['publish_settings']['schedule_time'] ?? '10:00'); ?>" />
            </td>
          </tr>

          <tr>
            <th><label><?php esc_html_e('有效开始时间', 'wp-ai-publish'); ?></label></th>
            <td>
              <input type="date" class="wp-ai-schedule-start-date" value="<?php echo esc_attr($schedule_start_date); ?>" />
              <input type="time" class="wp-ai-schedule-start-time" value="<?php echo esc_attr($schedule_start_time); ?>" />
              <input type="hidden" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][schedule_start]"
                class="wp-ai-schedule-start-hidden" value="<?php echo esc_attr($schedule_start); ?>" />
              <p class="description"><?php esc_html_e('可选：设置任务生效起始时间。留空表示立即生效。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label><?php esc_html_e('有效结束时间', 'wp-ai-publish'); ?></label></th>
            <td>
              <input type="date" class="wp-ai-schedule-end-date" value="<?php echo esc_attr($schedule_end_date); ?>" />
              <input type="time" class="wp-ai-schedule-end-time" value="<?php echo esc_attr($schedule_end_time); ?>" />
              <input type="hidden" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][schedule_end]"
                class="wp-ai-schedule-end-hidden" value="<?php echo esc_attr($schedule_end); ?>" />
              <p class="description"><?php esc_html_e('可选：设置任务失效时间。留空表示永不过期。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label><?php esc_html_e('任务状态', 'wp-ai-publish'); ?></label></th>
            <td>
              <label>
                <input type="checkbox" id="wp-ai-task-paused" <?php checked(!empty($task['publish_settings']['paused'])); ?> />
                <?php esc_html_e('暂停此任务（暂停后定时任务将跳过此任务）', 'wp-ai-publish'); ?>
              </label>
              <input type="hidden" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][paused]"
                id="wp-ai-task-paused-hidden" value="<?php echo !empty($task['publish_settings']['paused']) ? '1' : ''; ?>" />
              <p class="description"><?php esc_html_e('暂停后，定时任务不会执行此任务，但已生成的内容和设置不会丢失。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
        </table>

        <h2 id="task-generation" class="mb-4 mt-8 text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('生成策略', 'wp-ai-publish'); ?></h2>
        <table class="form-table">
          <tr>
            <th><label for="generation_count"><?php esc_html_e('单次生成数量', 'wp-ai-publish'); ?></label></th>
            <td><input type="number" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][ai_settings][generation_count]" value="<?php echo esc_attr($task['ai_settings']['generation_count'] ?? 10); ?>" class="small-text" />
              <p class="description"><?php esc_html_e('自动模式下建议填写1', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label for="task_language"><?php esc_html_e('目标语言', 'wp-ai-publish'); ?></label></th>
            <td>
              <select name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][ai_settings][language]" id="task_language">
                <?php
                $current_lang = $task['ai_settings']['language'] ?? wp_ai_publish_get_site_language();
                foreach (wp_ai_publish_get_languages() as $code => $name):
                ?>
                  <option value="<?php echo esc_attr($name); ?>" <?php selected($current_lang, $name); ?>><?php echo esc_html($name); ?></option>
                <?php endforeach; ?>
              </select>
              <p class="description"><?php esc_html_e('AI 生成文章时使用的目标语言。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label for="article_max_tokens"><?php esc_html_e('文章最大 Tokens', 'wp-ai-publish'); ?></label></th>
            <td><input type="number" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][article_max_tokens]" value="<?php echo esc_attr($task['publish_settings']['article_max_tokens'] ?? 2500); ?>" class="small-text"></td>
          </tr>
          <tr>
            <th><label for="article_temperature"><?php esc_html_e('文章生成温度', 'wp-ai-publish'); ?></label></th>
            <td><input type="number" step="0.01" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][article_temperature]" value="<?php echo esc_attr($task['publish_settings']['article_temperature'] ?? 0.7); ?>" class="small-text"></td>
          </tr>
        </table>
        <h2 id="task-images" class="mb-4 mt-8 text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('特色图片与高级设置', 'wp-ai-publish'); ?></h2>
        <table class="form-table">
          <tr>
            <th><?php esc_html_e('特色图片', 'wp-ai-publish'); ?></th>
            <td>
              <input type="hidden" id="featured_image_ids" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][featured_image_ids]" value="<?php echo esc_attr(implode(',', $task['publish_settings']['featured_image_ids'] ?? [])); ?>">
              <button type="button" class="button" id="select_featured_images"><?php esc_html_e('选择图片', 'wp-ai-publish'); ?></button>
              <div id="featured_images_preview" class="mt-3 flex flex-wrap gap-2">
                <?php
                foreach (($task['publish_settings']['featured_image_ids'] ?? []) as $fid) {
                  $src = wp_get_attachment_image_src($fid, 'thumbnail');
                  if ($src) {
                    echo '<div class="wp-ai-featured-image-item">';
                    echo '<img src="' . esc_url($src[0]) . '" alt="" />';
                    echo '<button type="button" class="wp-ai-remove-featured-image" data-id="' . esc_attr($fid) . '" aria-label="' . esc_attr__('移除特色图片', 'wp-ai-publish') . '"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>';
                    echo '</div>';
                  }
                }
                ?>
              </div>
              <p class="description"><?php esc_html_e('可以选择多张图片，进入媒体库以后按住 Ctrl 键进行多选', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><?php esc_html_e('正文插入特色图片', 'wp-ai-publish'); ?></th>
            <td>
              <label>
                <input type="checkbox" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][insert_featured_image]" value="1" <?php checked(!empty($task['publish_settings']['insert_featured_image'])); ?>>
                <?php esc_html_e('将特色图片插入文章正文', 'wp-ai-publish'); ?>
              </label>
              <div id="featured_image_position_wrap" class="mt-2<?php echo empty($task['publish_settings']['insert_featured_image']) ? ' hidden' : ''; ?>">
                <select name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][featured_image_position]">
                  <option value="top" <?php selected($task['publish_settings']['featured_image_position'] ?? '', 'top'); ?>><?php esc_html_e('文章头部', 'wp-ai-publish'); ?></option>
                  <option value="after_first_p" <?php selected($task['publish_settings']['featured_image_position'] ?? '', 'after_first_p'); ?>><?php esc_html_e('第一段后面', 'wp-ai-publish'); ?></option>
                </select>
              </div>
              <p class="description"><?php esc_html_e('开启后，文章发布时自动将特色图片插入到正文指定位置', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
        </table>
      </div>

      <div class="sticky bottom-0 z-20 mt-5 flex flex-col gap-3 rounded-[var(--wpa-radius-surface)] bg-white/95 p-4 shadow-[var(--wpa-shadow-md)] backdrop-blur sm:flex-row sm:items-center sm:justify-between">
        <div class="text-xs text-[var(--wpa-text-muted)]"><?php esc_html_e('保存后将返回任务列表；当前编辑只会更新此任务。', 'wp-ai-publish'); ?></div>
        <div class="flex flex-col gap-2 sm:flex-row">
          <a href="<?php echo esc_url($back_url); ?>" class="button button-secondary"><?php esc_html_e('返回列表', 'wp-ai-publish'); ?></a>
          <?php echo submit_button(__('保存任务', 'wp-ai-publish'), 'primary', 'submit', false); ?>
        </div>
      </div>
    </form>
  </div>
<?php
}

/**
 * 辅助函数：渲染隐藏的任务字段以防止保存时被覆盖。
 */
function wp_ai_render_hidden_task_fields(string $task_id, array $task): void
{
  // 递归展平数组，避免多维数组被转换为 "Array" 字符串
  $flatten_array_value = function ($val) use (&$flatten_array_value) {
    if (!is_array($val)) {
      return $val;
    }
    $result = [];
    foreach ($val as $v) {
      if (is_array($v)) {
        // 递归展平内层数组
        $flat = $flatten_array_value($v);
        if (is_array($flat)) {
          $result = array_merge($result, $flat);
        } else {
          $result[] = $flat;
        }
      } else {
        $result[] = $v;
      }
    }
    return $result;
  };

  foreach ($task as $key => $val) {
    if ($key === 'categories') {
      foreach ($val as $cat_name => $cat_cfg) {
        foreach ($cat_cfg as $ckey => $cval) {
          if (is_array($cval)) {
            // 使用展平函数处理数组，避免嵌套数组变成 "Array"
            $flat = $flatten_array_value($cval);
            $cval = implode(',', $flat);
          }
          printf(
            '<input type="hidden" name="wp_ai_publish_config[tasks][%s][categories][%s][%s]" value="%s" />',
            esc_attr($task_id),
            esc_attr($cat_name),
            esc_attr($ckey),
            esc_attr($cval)
          );
        }
      }
    } elseif (is_array($val)) {
      foreach ($val as $sk => $sv) {
        if (is_array($sv)) {
          foreach ($sv as $svv) {
            printf(
              '<input type="hidden" name="wp_ai_publish_config[tasks][%s][%s][%s][]" value="%s" />',
              esc_attr($task_id),
              esc_attr($key),
              esc_attr($sk),
              esc_attr($svv)
            );
          }
        } else {
          printf(
            '<input type="hidden" name="wp_ai_publish_config[tasks][%s][%s][%s]" value="%s" />',
            esc_attr($task_id),
            esc_attr($key),
            esc_attr($sk),
            esc_attr($sv)
          );
        }
      }
    } else {
      printf(
        '<input type="hidden" name="wp_ai_publish_config[tasks][%s][%s]" value="%s" />',
        esc_attr($task_id),
        esc_attr($key),
        esc_attr($val)
      );
    }
  }
}

/**
 * 渲染 API 配置页面。
 */
function wp_ai_publish_api_page(): void
{
  if (!current_user_can('manage_options')) {
    return;
  }

  $config = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  $configured = !empty($config['api']['api_key']);
?>
  <div id="wp-ai-main" tabindex="-1" class="wrap wp-ai-admin" x-data="{ showKey: false }">
    <a href="#wp-ai-main" class="wpa-skip-link"><?php esc_html_e('跳到主内容', 'wp-ai-publish'); ?></a>
    <div class="mx-auto w-full max-w-3xl">
      <div>
        <h1 class="text-2xl font-semibold leading-8 text-[var(--wpa-text)]"><?php esc_html_e('API 配置', 'wp-ai-publish'); ?></h1>
        <p class="mt-1 text-sm leading-6 text-[var(--wpa-text-secondary)]"><?php esc_html_e('配置 AI 接口地址、密钥和模型；密钥只保存在当前站点数据库配置中。', 'wp-ai-publish'); ?></p>
      </div>

      <?php settings_errors('wp_ai_publish_options'); ?>

      <div class="wpa-panel mt-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('AI 接口配置', 'wp-ai-publish'); ?></h2>
            <p class="mt-1 text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('支持 OpenAI 兼容接口。', 'wp-ai-publish'); ?></p>
          </div>
          <span class="wpa-status-badge <?php echo $configured ? 'wpa-status-success' : 'wpa-status-neutral'; ?>">
            <i class="fa-solid <?php echo $configured ? 'fa-circle-check' : 'fa-circle-minus'; ?>" aria-hidden="true"></i>
            <span><?php echo $configured ? esc_html__('已配置', 'wp-ai-publish') : esc_html__('未配置', 'wp-ai-publish'); ?></span>
          </span>
        </div>

        <form method="post" action="options.php" class="mt-6 space-y-5">
          <?php settings_fields('wp_ai_publish_options'); ?>
          <input type="hidden" name="wp_ai_submit_section" value="api" />

          <div>
            <label for="api_key" class="block text-sm font-semibold leading-5 text-[var(--wpa-text)]"><?php esc_html_e('API Key', 'wp-ai-publish'); ?></label>
            <div class="mt-2 flex flex-col gap-2 sm:flex-row">
              <input type="password" :type="showKey ? 'text' : 'password'" name="wp_ai_publish_config[api][api_key]" id="api_key"
                value="<?php echo esc_attr($config['api']['api_key']); ?>" class="min-h-10 flex-1 rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm text-[var(--wpa-text)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1" autocomplete="off" />
              <button type="button" class="button" @click="showKey = !showKey" :aria-label="showKey ? '<?php echo esc_js(__('隐藏 API Key', 'wp-ai-publish')); ?>' : '<?php echo esc_js(__('显示 API Key', 'wp-ai-publish')); ?>'">
                <i class="fa-solid" :class="showKey ? 'fa-eye-slash' : 'fa-eye'" aria-hidden="true"></i>
                <span x-text="showKey ? '<?php echo esc_js(__('隐藏', 'wp-ai-publish')); ?>' : '<?php echo esc_js(__('显示', 'wp-ai-publish')); ?>'"></span>
              </button>
            </div>
          </div>

          <div>
            <label for="api_base_url" class="block text-sm font-semibold leading-5 text-[var(--wpa-text)]"><?php esc_html_e('Base URL', 'wp-ai-publish'); ?></label>
            <input type="text" name="wp_ai_publish_config[api][base_url]" id="api_base_url"
              value="<?php echo esc_attr($config['api']['base_url']); ?>" class="mt-2 min-h-10 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm text-[var(--wpa-text)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1" />
            <p class="mt-1.5 text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('填写 AI 服务的 OpenAI 兼容接口地址。', 'wp-ai-publish'); ?></p>
          </div>

          <div>
            <label for="api_model" class="block text-sm font-semibold leading-5 text-[var(--wpa-text)]"><?php esc_html_e('Model', 'wp-ai-publish'); ?></label>
            <input type="text" name="wp_ai_publish_config[api][model]" id="api_model"
              value="<?php echo esc_attr($config['api']['model']); ?>" class="mt-2 min-h-10 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm text-[var(--wpa-text)] focus:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1" />
          </div>

          <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <?php echo submit_button(__('保存配置', 'wp-ai-publish'), 'primary', 'submit', false); ?>
          </div>
        </form>

        <div class="mt-6 flex items-start gap-3 rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-info-bg)] p-4 text-sm leading-6 text-[var(--wpa-info)]">
          <i class="fa-solid fa-shield-halved mt-1" aria-hidden="true"></i>
          <div><?php esc_html_e('安全提示：API Key 保存在 WordPress 数据库配置中，不写入代码、README、日志或 Git 提交。', 'wp-ai-publish'); ?></div>
        </div>
      </div>
    </div>
  </div>
<?php
}

/**
 * 渲染运行日志查阅页面。
 */
/**
 * 解析单行日志，用于后台结构化展示（仅 UI 展示，不改变日志存储）。
 *
 * @param string $line 原始日志行
 * @return array<string, string>
 */
function wp_ai_parse_log_line(string $line): array
{
  $time = '';
  $message = $line;
  if (preg_match('/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\s+(.*)$/s', $line, $m)) {
    $time = $m[1];
    $message = $m[2];
  }

  $level = 'INFO';
  foreach (['ERROR', 'WARNING', 'DEBUG', 'INFO'] as $candidate) {
    if (strpos($message, '[' . $candidate . ']') !== false) {
      $level = $candidate;
      break;
    }
  }

  $module = 'other';
  $module_label = __('其他', 'wp-ai-publish');
  if (strpos($message, '[geo]') !== false || strpos($message, '[geo-ajax]') !== false || strpos($message, '[geo-sidebar]') !== false) {
    $module = 'geo';
    $module_label = __('GEO', 'wp-ai-publish');
  } elseif (strpos($message, '[core]') !== false) {
    $module = 'core';
    $module_label = __('核心', 'wp-ai-publish');
  } elseif (strpos($message, '[CRON]') !== false) {
    $module = 'cron';
    $module_label = __('定时', 'wp-ai-publish');
  } elseif (strpos($message, '[config]') !== false) {
    $module = 'config';
    $module_label = __('配置', 'wp-ai-publish');
  } elseif (strpos($message, '[admin-menu]') !== false) {
    $module = 'admin';
    $module_label = __('界面', 'wp-ai-publish');
  }

  $summary = preg_replace('/^(\[(?:ERROR|WARNING|DEBUG|INFO|CRON|geo|geo-ajax|geo-sidebar|core|config|admin-menu)\]\s*)+/i', '', $message);
  $summary = is_string($summary) ? trim($summary) : trim($message);

  return [
    'time' => $time,
    'level' => $level,
    'module' => $module,
    'module_label' => $module_label,
    'summary' => $summary,
    'raw' => $line,
  ];
}

/**
 * 渲染结构化日志行（仅 UI 展示）。
 *
 * @param array<int, string> $logs 日志行（按最新优先）
 * @return string
 */
function wp_ai_render_log_rows(array $logs): string
{
  if (empty($logs)) {
    return '<div class="p-8 text-center"><div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-[var(--wpa-surface-muted)] text-[var(--wpa-text-muted)]"><i class="fa-solid fa-terminal text-lg" aria-hidden="true"></i></div><h2 class="mt-3 text-base font-semibold text-[var(--wpa-text)]">' . esc_html__('暂无运行日志', 'wp-ai-publish') . '</h2><p class="mt-1 text-sm text-[var(--wpa-text-secondary)]">' . esc_html__('开启详细日志并执行任务后，日志会显示在这里。', 'wp-ai-publish') . '</p></div>';
  }

  $html = '';
  foreach ($logs as $line) {
    $entry = wp_ai_parse_log_line((string) $line);
    $level = $entry['level'];
    $badge_class = 'wpa-status-info';
    $level_icon = 'fa-circle-info';
    if ($level === 'ERROR') {
      $badge_class = 'wpa-status-error';
      $level_icon = 'fa-circle-exclamation';
    } elseif ($level === 'WARNING') {
      $badge_class = 'wpa-status-warning';
      $level_icon = 'fa-triangle-exclamation';
    } elseif ($level === 'DEBUG') {
      $badge_class = 'wpa-status-neutral';
      $level_icon = 'fa-bug';
    }

    $html .= '<details class="wpa-log-row" data-level="' . esc_attr($level) . '">';
    $html .= '<summary>';
    $html .= '<span class="font-mono text-xs tabular-nums text-[var(--wpa-text-secondary)]">' . esc_html($entry['time'] ?: '—') . '</span>';
    $html .= '<span class="wpa-status-badge w-fit ' . esc_attr($badge_class) . '"><i class="fa-solid ' . esc_attr($level_icon) . '" aria-hidden="true"></i><span>' . esc_html($level) . '</span></span>';
    $html .= '<span class="w-fit rounded-full bg-[var(--wpa-surface-muted)] px-2.5 py-1 text-xs font-semibold text-[var(--wpa-text-secondary)]">' . esc_html($entry['module_label']) . '</span>';
    $html .= '<span class="text-sm leading-6 text-[var(--wpa-text)]">' . esc_html($entry['summary']) . '</span>';
    $html .= '<span class="wpa-log-chevron"><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></span>';
    $html .= '</summary>';
    $html .= '<div class="wpa-log-detail"><pre>' . esc_html($entry['raw']) . '</pre></div>';
    $html .= '</details>';
  }
  return $html;
}

/**
 * 渲染运行日志查阅页面。
 */
function wp_ai_publish_log_page(): void
{
  if (!current_user_can('manage_options')) {
    return;
  }

  $config = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  // phpcs:disable WordPress.Security.NonceVerification.Recommended
  $filters = [
    'show_geo'    => isset($_GET['show_geo'])    ? (int) $_GET['show_geo'] : 1,
    'show_cron'   => isset($_GET['show_cron'])   ? (int) $_GET['show_cron'] : 1,
    'show_config' => isset($_GET['show_config']) ? (int) $_GET['show_config'] : 1,
    'show_admin'  => isset($_GET['show_admin'])  ? (int) $_GET['show_admin'] : 1,
    'show_core'   => isset($_GET['show_core'])   ? (int) $_GET['show_core'] : 1,
    'show_other'  => isset($_GET['show_other'])  ? (int) $_GET['show_other'] : 1,
  ];
  // phpcs:enable

  $all_logs = get_option('wp_ai_publish_log', []);
  $filtered_logs = wp_ai_publish_filter_logs($all_logs, $filters);
  $filtered_logs = array_reverse($filtered_logs);
  $initial_content = implode("\n", $filtered_logs);

  $base_url = admin_url('admin.php?page=wp-ai-publish-log');
  $total_logs = count($all_logs);
?>
  <div id="wp-ai-main" tabindex="-1" class="wrap wp-ai-admin wp-ai-log-page">
    <a href="#wp-ai-main" class="wpa-skip-link"><?php esc_html_e('跳到主内容', 'wp-ai-publish'); ?></a>
    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
      <div>
        <h1 class="text-2xl font-semibold leading-8 text-[var(--wpa-text)]"><?php esc_html_e('运行日志', 'wp-ai-publish'); ?></h1>
        <p class="mt-1 max-w-3xl text-sm leading-6 text-[var(--wpa-text-secondary)]"><?php esc_html_e('实时显示最近的系统运行记录，可按模块筛选并展开原始详情。ERROR 始终显示；点击过滤后页面刷新生效。', 'wp-ai-publish'); ?></p>
      </div>
      <button type="button" id="wp_ai_clear_log" class="button button-secondary">
        <i class="fa-solid fa-broom" aria-hidden="true"></i><?php esc_html_e('清除日志', 'wp-ai-publish'); ?>
      </button>
    </div>

    <div class="wpa-panel mt-5 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
      <div class="flex items-center gap-3">
        <span class="flex h-9 w-9 items-center justify-center rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary-tint)] text-[var(--wpa-primary)]"><i class="fa-solid fa-terminal" aria-hidden="true"></i></span>
        <div>
          <div class="text-sm font-semibold text-[var(--wpa-text)]"><?php esc_html_e('记录详细运行日志', 'wp-ai-publish'); ?></div>
          <div class="text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('排查问题时开启，生产环境建议关闭。', 'wp-ai-publish'); ?></div>
        </div>
      </div>
      <label class="wpa-switch">
        <input type="checkbox" name="enable_log" id="enable_log" value="1" <?php checked(!empty($config['basic']['enable_log'])); ?>
          onchange="var c=this; jQuery.post(ajaxurl, {action:'wp_ai_toggle_log', _ajax_nonce: wp_ai.nonce, enabled: c.checked?1:0}).fail(function(){c.checked=!c.checked;});" />
        <span class="wpa-switch-track"><span class="wpa-switch-knob"></span></span>
        <span class="text-sm font-medium text-[var(--wpa-text)]"><?php esc_html_e('开启详细运行日志', 'wp-ai-publish'); ?></span>
      </label>
    </div>

    <div class="wpa-panel mt-5">
      <div class="flex flex-wrap items-center gap-2">
        <span class="mr-1 text-xs font-semibold text-[var(--wpa-text-secondary)]"><?php esc_html_e('模块过滤：', 'wp-ai-publish'); ?></span>
        <?php
        $filter_items = [
          'show_geo'    => __('GEO', 'wp-ai-publish'),
          'show_core'   => __('核心', 'wp-ai-publish'),
          'show_cron'   => __('定时', 'wp-ai-publish'),
          'show_config' => __('配置', 'wp-ai-publish'),
          'show_admin'  => __('界面', 'wp-ai-publish'),
          'show_other'  => __('其他', 'wp-ai-publish'),
        ];
        foreach ($filter_items as $key => $label):
          $checked = !empty($filters[$key]);
          $url = add_query_arg(array_merge($filters, [$key => $checked ? '0' : '1']), $base_url);
        ?>
          <a href="<?php echo esc_url($url); ?>" class="wpa-chip <?php echo $checked ? 'is-active' : ''; ?>">
            <i class="fa-solid <?php echo $checked ? 'fa-circle-check' : 'fa-circle'; ?>" aria-hidden="true"></i>
            <span><?php echo esc_html($label); ?></span>
          </a>
        <?php endforeach; ?>
        <span class="ml-auto text-xs tabular-nums text-[var(--wpa-text-muted)]">
          <?php printf(esc_html__('共 %d 条（显示 %d 条）', 'wp-ai-publish'), $total_logs, count($filtered_logs)); ?>
        </span>
      </div>
    </div>

    <textarea id="wp_ai_log" class="hidden" readonly aria-hidden="true"><?php echo esc_textarea($initial_content); ?></textarea>
    <div id="wp_ai_log_list" class="mt-5 overflow-hidden rounded-[var(--wpa-radius-surface)] bg-[var(--wpa-surface)] shadow-[var(--wpa-shadow-sm)]">
      <?php echo wp_ai_render_log_rows($filtered_logs); ?>
    </div>
  </div>
<?php
}

/**
 * 根据过滤器过滤日志条目。
 *
 * @param  array $logs    日志条目
 * @param  array $filters 过滤选项
 * @return array
 */
function wp_ai_publish_filter_logs(array $logs, array $filters): array
{
  $show_geo    = !empty($filters['show_geo']);
  $show_core   = !empty($filters['show_core']);
  $show_cron   = !empty($filters['show_cron']);
  $show_config = !empty($filters['show_config']);
  $show_admin  = !empty($filters['show_admin']);
  $show_other  = !empty($filters['show_other']);

  if (!$show_geo && !$show_core && !$show_cron && !$show_config && !$show_admin && !$show_other) {
    return $logs;
  }

  $filtered = [];
  foreach ($logs as $entry) {
    if (strpos($entry, '[ERROR]') !== false) { $filtered[] = $entry; continue; }
    if ($show_geo    && (strpos($entry, '[geo]') !== false || strpos($entry, '[geo-ajax]') !== false || strpos($entry, '[geo-sidebar]') !== false)) { $filtered[] = $entry; continue; }
    if ($show_core   && strpos($entry, '[core]') !== false)   { $filtered[] = $entry; continue; }
    if ($show_cron   && strpos($entry, '[CRON]') !== false)   { $filtered[] = $entry; continue; }
    if ($show_config && strpos($entry, '[config]') !== false) { $filtered[] = $entry; continue; }
    if ($show_admin  && strpos($entry, '[admin-menu]') !== false) { $filtered[] = $entry; continue; }
    if ($show_other) {
      $known = strpos($entry, '[geo]') !== false || strpos($entry, '[geo-ajax]') !== false || strpos($entry, '[geo-sidebar]') !== false
            || strpos($entry, '[core]') !== false || strpos($entry, '[CRON]') !== false
            || strpos($entry, '[config]') !== false || strpos($entry, '[admin-menu]') !== false;
      if (!$known) { $filtered[] = $entry; }
    }
  }
  return $filtered;
}

/**
 * 渲染 Prompt 指令模板管理页面（支持多模板 CRUD）。
 */
function wp_ai_publish_prompt_page(): void
{
  if (!current_user_can('manage_options')) {
    return;
  }

  $config    = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  $templates = $config['prompt_templates'] ?? [];

  // 判断当前模式: list（列表）or edit（编辑/新建）
  // phpcs:disable WordPress.Security.NonceVerification.Recommended
  $mode       = isset($_GET['action']) ? sanitize_text_field(wp_unslash($_GET['action'])) : 'list';
  $edit_id    = isset($_GET['template_id']) ? sanitize_text_field(wp_unslash($_GET['template_id'])) : '';
  // phpcs:enable

  // 当前正在编辑的模板数据
  $tpl = [];
  if ($mode === 'edit' && !empty($edit_id) && isset($templates[$edit_id])) {
    $tpl = $templates[$edit_id];
  }
  if ($mode === 'new') {
    $copy_id = isset($_GET['copy_id']) ? sanitize_text_field($_GET['copy_id']) : '';
    $edit_id = '';

    if (!empty($copy_id) && isset($templates[$copy_id])) {
      $tpl = $templates[$copy_id];
      $tpl['name'] .= ' ' . __('(复制)', 'wp-ai-publish');
    } else {
      $tpl = [
        'name'                 => '',
        'site_intro'           => '',
        'content_purpose'      => '',
        'site_context'         => '',
        'title_requirements'   => '',
        'summary_requirements' => '',
        'geo_company_info'      => '',
        'geo_writing_rules'     => defined('WP_AI_GEO_DEFAULT_RULES') ? WP_AI_GEO_DEFAULT_RULES : '',
        'geo_extra_default'     => "禁止自行编造任何数据、客户、案例、认证、专利。\n所有企业相关内容必须真实存在，如企业没有提供某项信息则跳过。\n禁止夸大宣传和使用无法验证的数据。",
        'geo_inspection_rules'  => defined('WP_AI_GEO_DEFAULT_INSPECTION_RULES') ? WP_AI_GEO_DEFAULT_INSPECTION_RULES : '',
      ];
    }
  }

  $page_url = admin_url('admin.php?page=wp-ai-publish-prompt');

  // 计算「默认值」：从默认模板取值，空则回退到旧版 prompt_template/site_info
  $default_tpl  = $config['prompt_templates']['default'] ?? [];
  $legacy_pt    = $config['prompt_template'] ?? [];
  $legacy_si    = $config['site_info'] ?? [];
  $tpl_defaults = [
    'name'                 => (!empty($default_tpl['name']) ? $default_tpl['name'] : ''),
    'site_intro'           => (!empty($default_tpl['site_intro']) ? $default_tpl['site_intro'] : ($legacy_si['site_intro'] ?? '')),
    'content_purpose'      => (!empty($default_tpl['content_purpose']) ? $default_tpl['content_purpose'] : ($legacy_si['content_purpose'] ?? '')),
    'site_context'         => (!empty($default_tpl['site_context']) ? $default_tpl['site_context'] : ($legacy_si['site_context'] ?? '')),
    'title_requirements'   => (!empty($default_tpl['title_requirements']) ? $default_tpl['title_requirements'] : ($legacy_pt['title_requirements'] ?? '')),
    'summary_requirements' => (!empty($default_tpl['summary_requirements']) ? $default_tpl['summary_requirements'] : ($legacy_pt['summary_requirements'] ?? '')),
    // ↓↓↓ GEO 字段 ↓↓↓
    'geo_company_info'     => $default_tpl['geo_company_info'] ?? '',
    'geo_writing_rules'    => $default_tpl['geo_writing_rules'] ?? (defined('WP_AI_GEO_DEFAULT_RULES') ? WP_AI_GEO_DEFAULT_RULES : ''),
    'geo_extra_default'    => $default_tpl['geo_extra_default'] ?? "禁止自行编造任何数据、客户、案例、认证、专利。\n所有企业相关内容必须真实存在，如企业没有提供某项信息则跳过。\n禁止夸大宣传和使用无法验证的数据。",
    'geo_inspection_rules' => $default_tpl['geo_inspection_rules'] ?? (defined('WP_AI_GEO_DEFAULT_INSPECTION_RULES') ? WP_AI_GEO_DEFAULT_INSPECTION_RULES : ''),
  ];
  wp_add_inline_script('wp-ai-publish-js', 'var wp_ai_tpl_defaults = ' . wp_json_encode($tpl_defaults) . ';', 'before');

  // 传递默认 GEO 规则到前端（用于恢复默认按钮）
  $geo_default_rules        = defined('WP_AI_GEO_DEFAULT_RULES') ? WP_AI_GEO_DEFAULT_RULES : '';
  $geo_default_inspection   = defined('WP_AI_GEO_DEFAULT_INSPECTION_RULES') ? WP_AI_GEO_DEFAULT_INSPECTION_RULES : '';
  wp_add_inline_script('wp-ai-publish-js', 'var wp_ai_geo_defaults = {'
    . ' rules: ' . wp_json_encode($geo_default_rules) . ','
    . ' inspection: ' . wp_json_encode($geo_default_inspection)
    . ' };', 'before');
?>
  <div id="wp-ai-main" tabindex="-1" class="wrap wp-ai-admin">
    <a href="#wp-ai-main" class="wpa-skip-link"><?php esc_html_e('跳到主内容', 'wp-ai-publish'); ?></a>
    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
      <div>
        <?php if ($mode !== 'list'): ?>
          <a href="<?php echo esc_url($page_url); ?>" class="inline-flex min-h-8 items-center gap-1.5 rounded-[var(--wpa-radius-control)] px-2 py-1 text-sm font-medium text-[var(--wpa-primary)] hover:bg-[var(--wpa-primary-tint)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2">
            <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
            <span><?php esc_html_e('返回模板列表', 'wp-ai-publish'); ?></span>
          </a>
        <?php endif; ?>
        <h1 class="mt-2 text-2xl font-semibold leading-8 text-[var(--wpa-text)]"><?php esc_html_e('指令模板管理', 'wp-ai-publish'); ?></h1>
        <p class="mt-1 max-w-3xl text-sm leading-6 text-[var(--wpa-text-secondary)]"><?php esc_html_e('维护发送给 AI 的站点定位、标题摘要要求以及 GEO 写作与检测规则。', 'wp-ai-publish'); ?></p>
      </div>
      <?php if ($mode === 'list'): ?>
        <a href="<?php echo esc_url(add_query_arg('action', 'new', $page_url)); ?>" class="inline-flex min-h-9 shrink-0 items-center justify-center gap-2 rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary)] px-3.5 py-2 text-sm font-semibold text-white shadow-[var(--wpa-shadow-xs)] hover:bg-[var(--wpa-primary-hover)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2">
          <i class="fa-solid fa-plus" aria-hidden="true"></i><span><?php esc_html_e('添加新模板', 'wp-ai-publish'); ?></span>
        </a>
      <?php endif; ?>
    </div>

    <?php settings_errors('wp_ai_publish_options'); ?>

    <?php if ($mode === 'list'): ?>

      <!-- ===== 模板列表视图 ===== -->
      <p class="mt-4 max-w-3xl text-sm leading-6 text-[var(--wpa-text-secondary)]"><?php esc_html_e('在此设置发给 AI 的指令模板，每个模板包含网站定位描述与生成要求。在任务管理中可选择使用哪个模板来驱动生成任务。', 'wp-ai-publish'); ?></p>

      <?php if (empty($templates)): ?>
        <div class="notice notice-warning">
          <p><?php esc_html_e('暂无指令模板，请点击右上角"添加新模板"。', 'wp-ai-publish'); ?></p>
        </div>
      <?php else: ?>
        <table class="wp-list-table widefat striped mt-5">
          <thead>
            <tr>
              <th><?php esc_html_e('模板名称', 'wp-ai-publish'); ?></th>
              <th><?php esc_html_e('网站介绍（预览）', 'wp-ai-publish'); ?></th>
              <th><?php esc_html_e('操作', 'wp-ai-publish'); ?></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($templates as $t_id => $t): ?>
              <tr>
                <td>
                  <div class="flex items-center gap-2">
                    <strong class="text-[var(--wpa-text)]"><?php echo esc_html($t['name'] ?? $t_id); ?></strong>
                    <?php if ($t_id === 'default'): ?>
                      <span class="wpa-status-badge wpa-status-warning"><i class="fa-solid fa-star" aria-hidden="true"></i><span><?php esc_html_e('系统默认', 'wp-ai-publish'); ?></span></span>
                    <?php endif; ?>
                  </div>
                  <div class="mt-0.5 text-xs text-[var(--wpa-text-muted)]"><?php echo esc_html($t_id); ?></div>
                </td>
                <td><?php echo esc_html(mb_substr($t['site_intro'] ?? '', 0, 80) . (mb_strlen($t['site_intro'] ?? '') > 80 ? '…' : '')); ?></td>
                <td>
                  <a href="<?php echo esc_url(add_query_arg(['action' => 'edit', 'template_id' => $t_id], $page_url)); ?>" class="button button-small"><i class="fa-solid fa-pen" aria-hidden="true"></i><?php esc_html_e('编辑', 'wp-ai-publish'); ?></a>
                  <a href="<?php echo esc_url(add_query_arg(['action' => 'new', 'copy_id' => $t_id], $page_url)); ?>" class="button button-small"><i class="fa-solid fa-copy" aria-hidden="true"></i><?php esc_html_e('复制', 'wp-ai-publish'); ?></a>
                  <?php if ($t_id !== 'default'): ?>
                    <button type="button" class="button button-small wp-ai-delete-tpl wpa-danger-button" data-id="<?php echo esc_attr($t_id); ?>">
                      <i class="fa-solid fa-trash-can" aria-hidden="true"></i><?php esc_html_e('删除', 'wp-ai-publish'); ?>
                    </button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>

    <?php else: ?>

      <!-- ===== 新增 / 编辑视图 ===== -->
      <p class="description">
        <?php echo $mode === 'new'
          ? esc_html__('创建新的指令模板，保存后可在生成任务中选择使用。', 'wp-ai-publish')
          : esc_html__('修改此指令模板的内容与要求，保存将立即生效。', 'wp-ai-publish'); ?>
      </p>

      <div class="mt-4 flex flex-wrap items-center gap-3">
        <button type="button" id="wp_ai_import_tpl_defaults" class="button button-secondary">
          <i class="fa-solid fa-file-import" aria-hidden="true"></i><?php esc_html_e('一键导入默认值', 'wp-ai-publish'); ?>
        </button>
        <span class="description"><?php esc_html_e('从"默认模板"填充字段内容，空字段使用旧版配置兜底。', 'wp-ai-publish'); ?></span>
      </div>

      <form method="post" action="options.php" class="wpa-panel mt-4" x-data="{ geoOpen: false }">
        <?php settings_fields('wp_ai_publish_options'); ?>
        <input type="hidden" name="wp_ai_submit_section" value="prompt" />
        <?php if ($mode === 'new'): ?>
          <input type="hidden" name="_wp_http_referer" value="<?php echo esc_url($page_url); ?>" />
        <?php endif; ?>
        <!-- 传递当前正在编辑的 ID（new 时由此字段驱动生成新 ID）-->
        <input type="hidden" id="wp_ai_tpl_edit_id" name="wp_ai_tpl_edit_id" value="<?php echo esc_attr($edit_id); ?>" />

        <?php
        // 将所有其他模板原样回传，防止被清空
        foreach ($templates as $t_id => $t) {
          if ($t_id === $edit_id) continue; // 当前编辑的走下面表单
          foreach ($t as $field => $val) {
            printf(
              '<input type="hidden" name="wp_ai_publish_config[prompt_templates][%s][%s]" value="%s" />' . "\n",
              esc_attr($t_id),
              esc_attr($field),
              esc_attr($val ?? '')
            );
          }
        }
        ?>

        <h2 class="mb-3 text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php echo $mode === 'new' ? esc_html__('新建指令模板', 'wp-ai-publish') : esc_html__('编辑指令模板', 'wp-ai-publish'); ?></h2>

        <?php
        // 生成一个新的唯一 ID（仅新建时）
        $new_generated_id = 'tpl_' . time();
        $current_tpl_id   = ($mode === 'new') ? $new_generated_id : $edit_id;
        ?>
        <input type="hidden" name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][__id]"
          value="<?php echo esc_attr($current_tpl_id); ?>" />

        <table class="form-table">
          <tr>
            <th><label for="tpl_name"><?php esc_html_e('模板名称', 'wp-ai-publish'); ?></label></th>
            <td>
              <input type="text" id="tpl_name"
                name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][name]"
                value="<?php echo esc_attr($tpl['name'] ?? ''); ?>"
                class="regular-text" required />
              <p class="description"><?php esc_html_e('模板的显示名称，用于在生成任务中选择。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label for="tpl_site_intro"><?php esc_html_e('网站介绍', 'wp-ai-publish'); ?></label></th>
            <td>
              <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][site_intro]"
                id="tpl_site_intro" rows="4" cols="60"><?php echo esc_textarea($tpl['site_intro'] ?? ''); ?></textarea>
              <p class="description"><?php esc_html_e('简要描述网站主题与行业背景。AI 将据此确定文章的整体基调。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label for="tpl_content_purpose"><?php esc_html_e('内容目的', 'wp-ai-publish'); ?></label></th>
            <td>
              <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][content_purpose]"
                id="tpl_content_purpose" rows="4" cols="60"><?php echo esc_textarea($tpl['content_purpose'] ?? ''); ?></textarea>
              <p class="description"><?php esc_html_e('明确文章要达到的目标：专业教程、SEO引流、新闻资讯……', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label for="tpl_site_context"><?php esc_html_e('补充语境', 'wp-ai-publish'); ?></label></th>
            <td>
              <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][site_context]"
                id="tpl_site_context" rows="4" cols="60"><?php echo esc_textarea($tpl['site_context'] ?? ''); ?></textarea>
              <p class="description"><?php esc_html_e('额外约束：目标受众、禁忌词、必须观点等。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label for="tpl_title_req"><?php esc_html_e('标题生成要求', 'wp-ai-publish'); ?></label></th>
            <td>
              <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][title_requirements]"
                id="tpl_title_req" rows="10" cols="60"><?php echo esc_textarea($tpl['title_requirements'] ?? ''); ?></textarea>
              <p class="description"><?php esc_html_e('对标题的详细格式要求、禁止内容、示例等。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
          <tr>
            <th><label for="tpl_summary_req"><?php esc_html_e('摘要生成要求', 'wp-ai-publish'); ?></label></th>
            <td>
              <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][summary_requirements]"
                id="tpl_summary_req" rows="10" cols="60"><?php echo esc_textarea($tpl['summary_requirements'] ?? ''); ?></textarea>
              <p class="description"><?php esc_html_e('对摘要的结构要求、字数限制、语气风格等。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>
        </table>

        <div class="mt-8 rounded-[var(--wpa-radius-surface)] bg-[var(--wpa-surface-muted)] p-4">
          <button type="button" class="flex w-full items-center justify-between gap-3 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2" @click="geoOpen = !geoOpen" :aria-expanded="geoOpen.toString()">
            <span class="flex items-center gap-3">
              <span class="flex h-8 w-8 items-center justify-center rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary-tint)] text-[var(--wpa-primary)]"><i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i></span>
              <span>
                <span class="block text-lg font-semibold leading-7 text-[var(--wpa-text)]"><?php esc_html_e('GEO 文章改写设置', 'wp-ai-publish'); ?></span>
                <span class="block text-xs leading-5 text-[var(--wpa-text-muted)]"><?php esc_html_e('高级规则，默认折叠；点击展开。', 'wp-ai-publish'); ?></span>
              </span>
            </span>
            <i class="fa-solid fa-chevron-down text-[var(--wpa-text-muted)] transition-transform" :class="geoOpen ? 'rotate-180' : ''" aria-hidden="true"></i>
          </button>
          <div x-show="geoOpen" x-cloak class="mt-4">
          <div class="wpa-panel-muted mb-4 text-sm text-[var(--wpa-text-secondary)]">
            <?php esc_html_e('以下字段影响「GEO 优化」侧边栏的改写效果。如果留空则使用默认规则。你可以为不同模板编写不同的 GEO 规则，在编辑文章时按类型选择对应的模板。', 'wp-ai-publish'); ?>
          </div>
          <table class="form-table">
            <tr>
              <th><label for="tpl_geo_company_info"><?php esc_html_e('企业信息', 'wp-ai-publish'); ?></label></th>
              <td>
                <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][geo_company_info]"
                  id="tpl_geo_company_info" rows="6" cols="60" class="wpa-mono"><?php echo esc_textarea($tpl['geo_company_info'] ?? ''); ?></textarea>
                <p class="description"><?php esc_html_e('AI 改写时以此为背景进行专业优化。示例格式：', 'wp-ai-publish'); ?><br>
                  <code>企业名称：XX有限公司<br>品牌名称：XX品牌<br>官方网站：https://www.example.com/<br>行业领域：XX行业<br>主营产品：XX产品</code></p>
              </td>
            </tr>
            <tr>
              <th><label for="tpl_geo_writing_rules"><?php esc_html_e('GEO 写作规则', 'wp-ai-publish'); ?></label></th>
              <td>
                <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][geo_writing_rules]"
                  id="tpl_geo_writing_rules" rows="15" cols="60" class="wpa-mono"><?php echo esc_textarea($tpl['geo_writing_rules'] ?? ''); ?></textarea>
                <p class="description"><?php esc_html_e('包含角色定位、写作规则、参考文章结构、输出要求和自检清单。留空则使用内置默认规则。', 'wp-ai-publish'); ?></p>
                <p>
                  <button type="button" class="button button-secondary" id="wp_ai_geo_reset_rules" data-tpl-id="<?php echo esc_attr($current_tpl_id); ?>">
                    <?php esc_html_e('恢复默认写作规则', 'wp-ai-publish'); ?>
                  </button>
                </p>
              </td>
            </tr>
            <tr>
              <th><label for="tpl_geo_extra_default"><?php esc_html_e('默认补充要求（可选）', 'wp-ai-publish'); ?></label></th>
              <td>
                <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][geo_extra_default]"
                  id="tpl_geo_extra_default" rows="5" cols="60"><?php echo esc_textarea($tpl['geo_extra_default'] ?? ''); ?></textarea>
                <p class="description"><?php esc_html_e('每次改写的默认限制条件（如禁止编造、禁止夸大等）。用户在 Gutenberg 侧边栏可继续补充额外要求。留空则不添加额外限制。', 'wp-ai-publish'); ?></p>
              </td>
            </tr>
            <tr>
              <th><label for="tpl_geo_inspection_rules"><?php esc_html_e('GEO 检测评分规则', 'wp-ai-publish'); ?></label></th>
              <td>
                <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][geo_inspection_rules]"
                  id="tpl_geo_inspection_rules" rows="12" cols="60" class="wpa-mono"><?php echo esc_textarea($tpl['geo_inspection_rules'] ?? ''); ?></textarea>
                <p class="description"><?php esc_html_e('AI 对文章进行 GEO 质量检测评分时使用的标准。包含评分维度、权重、扣分项和输出格式要求。留空则使用内置默认规则。', 'wp-ai-publish'); ?></p>
                <p>
                  <button type="button" class="button button-secondary" id="wp_ai_geo_reset_inspection">
                    <?php esc_html_e('恢复默认检测规则', 'wp-ai-publish'); ?>
                  </button>
                </p>
              </td>
            </tr>
          </table>
          </div>
        </div>

        <div class="sticky bottom-0 z-20 mt-5 flex flex-col gap-3 rounded-[var(--wpa-radius-surface)] bg-white/95 p-4 shadow-[var(--wpa-shadow-md)] backdrop-blur sm:flex-row sm:items-center sm:justify-between">
          <div class="text-xs text-[var(--wpa-text-muted)]"><?php esc_html_e('保存后更改将立即用于新生成或新改写的任务。', 'wp-ai-publish'); ?></div>
          <div class="flex flex-col gap-2 sm:flex-row">
            <a href="<?php echo esc_url($page_url); ?>" class="button button-secondary"><?php esc_html_e('返回列表', 'wp-ai-publish'); ?></a>
            <?php echo submit_button($mode === 'new' ? __('创建模板', 'wp-ai-publish') : __('保存更改', 'wp-ai-publish'), 'primary', 'submit', false); ?>
          </div>
        </div>
      </form>

    <?php endif; ?>
  </div>
<?php
}
