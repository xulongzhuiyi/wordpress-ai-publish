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
 * 入队后台 JS 和 CSS（仅在本插件页面加载）。
 *
 * 将 WordPress 分类列表、ajax_url、nonce 通过 wp_localize_script 传给前端。
 *
 * @param  string $hook 当前后台页面 hook 名
 * @return void
 */
function wp_ai_publish_admin_scripts(string $hook): void
{
  if (strpos($hook, 'wp-ai-publish') === false) {
    return;
  }

  // 媒体库（特色图片选择器需要）
  wp_enqueue_media();

  $plugin_dir  = plugin_dir_path(__FILE__ . '/../');
  $plugin_url  = plugin_dir_url(__FILE__ . '/../');

  wp_enqueue_script(
    'wp-ai-publish-js',
    plugin_dir_url(dirname(__FILE__)) . 'admin.js',
    ['jquery', 'wp-i18n'],
    filemtime(plugin_dir_path(dirname(__FILE__)) . 'admin.js'),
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
 * @return array{text: string, color: string, bg_color: string}
 */
function wp_ai_get_task_status_badge(array $task): array
{
  $settings = $task['publish_settings'] ?? [];

  // 检查是否已暂停
  if (!empty($settings['paused'])) {
    return [
      'text' => __('[已暂停]', 'wp-ai-publish'),
      'color' => '#d63638',
      'bg_color' => '#fcf5f5',
    ];
  }

  // 检查是否已结束
  $schedule_end = $settings['schedule_end'] ?? '';
  if ($schedule_end !== '') {
    $current_dt = current_time('Y-m-d H:i');
    if ($current_dt > $schedule_end) {
      return [
        'text' => __('[已结束]', 'wp-ai-publish'),
        'color' => '#8b5c00',
        'bg_color' => '#fffbe5',
      ];
    }
  }

  // 正常进行中
  return [
    'text' => __('[进行中]', 'wp-ai-publish'),
    'color' => '#0073aa',
    'bg_color' => '#f0f8ff',
  ];
}

/**
 * 渲染任务列表视图。
 */
function wp_ai_publish_render_task_list(array $tasks, string $page_url): void
{
?>
  <div class="wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e('任务管理', 'wp-ai-publish'); ?></h1>
    <a href="<?php echo esc_url(add_query_arg('action', 'new', $page_url)); ?>" class="page-title-action"><?php esc_html_e('添加新任务', 'wp-ai-publish'); ?></a>
    <hr class="wp-header-end">

    <?php settings_errors('wp_ai_publish_options'); ?>

    <p class="description"><?php esc_html_e('不同任务可以拥有独立的分类、关键词、指令模板及发布频率。手动模式通过按钮执行；自动模式会按设定计划后台执行。', 'wp-ai-publish'); ?></p>

    <table class="wp-list-table widefat fixed striped" style="margin-top: 20px;">
      <thead>
        <tr>
          <th><?php esc_html_e('任务名称', 'wp-ai-publish'); ?></th>
          <th><?php esc_html_e('关联模板', 'wp-ai-publish'); ?></th>
          <th><?php esc_html_e('执行模式', 'wp-ai-publish'); ?></th>
          <th><?php esc_html_e('发布频率', 'wp-ai-publish'); ?></th>
          <th><?php esc_html_e('操作', 'wp-ai-publish'); ?></th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($tasks)): ?>
          <tr>
            <td colspan="5"><?php esc_html_e('暂无任务，请点击上方按钮新建。', 'wp-ai-publish'); ?></td>
          </tr>
          <?php else: foreach ($tasks as $id => $task):
            $execution_mode = $task['publish_settings']['execution_mode'] ?? 'manual';
            $mode_text = $execution_mode === 'auto' ? __('自动模式', 'wp-ai-publish') : __('手动模式', 'wp-ai-publish');
            $schedule = $task['publish_settings']['schedule_type'] ?? 'daily';
            $schedule_text = '';
            if ($schedule === 'daily') $schedule_text = __('每日发布', 'wp-ai-publish');
            elseif ($schedule === 'weekly') $schedule_text = __('每周发布', 'wp-ai-publish');
            elseif ($schedule === 'monthly') $schedule_text = __('每月发布', 'wp-ai-publish');
          ?>
            <tr>
              <td>
                <strong><?php echo esc_html($task['name'] ?? $id); ?></strong>
                <br><small style="color:#666;"><?php echo esc_html($id); ?></small>
              </td>
              <td><?php echo esc_html($task['prompt_template_id'] ?? 'default'); ?></td>
              <td><?php echo esc_html($mode_text); ?></td>
              <td>
                <?php 
                  $badge = wp_ai_get_task_status_badge($task);
                  echo esc_html($schedule_text);
                ?>
                <span style="color:<?php echo esc_attr($badge['color']); ?>;background:<?php echo esc_attr($badge['bg_color']); ?>;font-weight:600;font-size:12px;margin-left:4px;padding:2px 6px;border-radius:3px;display:inline-block;"><?php echo esc_html($badge['text']); ?></span>
              </td>
              <td>
                <?php 
                  $is_paused = !empty($task['publish_settings']['paused']);
                  $schedule_end = $task['publish_settings']['schedule_end'] ?? '';
                  $is_ended = ($schedule_end !== '' && current_time('Y-m-d H:i') > $schedule_end);
                ?>
                <?php if ($is_paused): ?>
                  <button type="button" class="button button-small wp-ai-toggle-pause-task button-primary" data-id="<?php echo esc_attr($id); ?>" style="background:#46b450;border-color:#46b450;"><?php esc_html_e('恢复', 'wp-ai-publish'); ?></button>
                <?php elseif ($is_ended): ?>
                  <button type="button" class="button button-small" style="color:#999;border-color:#999;cursor:not-allowed;" disabled><?php esc_html_e('暂停', 'wp-ai-publish'); ?></button>
                <?php else: ?>
                  <button type="button" class="button button-small wp-ai-toggle-pause-task" data-id="<?php echo esc_attr($id); ?>" style="color:#d63638;border-color:#d63638;"><?php esc_html_e('暂停', 'wp-ai-publish'); ?></button>
                <?php endif; ?>
                <a href="<?php echo esc_url(add_query_arg(['action' => 'edit', 'task_id' => $id], $page_url)); ?>" class="button button-small"><?php esc_html_e('编辑', 'wp-ai-publish'); ?></a>
                <a href="<?php echo esc_url(add_query_arg(['action' => 'new', 'copy_id' => $id], $page_url)); ?>" class="button button-small"><?php esc_html_e('复制', 'wp-ai-publish'); ?></a>
                <button type="button" class="button button-small wp-ai-delete-task" data-id="<?php echo esc_attr($id); ?>" style="color:#d63638; border-color:#d63638;"><?php esc_html_e('删除', 'wp-ai-publish'); ?></button>
                <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-publish-results&task_id=' . $id)); ?>" class="button button-small button-primary"><?php esc_html_e('查看结果', 'wp-ai-publish'); ?></a>
              </td>
            </tr>
        <?php endforeach;
        endif; ?>
      </tbody>
    </table>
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
  $current_task_id = isset($_GET['task_id']) ? sanitize_text_field($_GET['task_id']) : '';

  if (empty($current_task_id) && !empty($tasks)) {
    $current_task_id = array_key_first($tasks);
  }

  $current_task = $tasks[$current_task_id] ?? null;
?>
  <div class="wrap">
    <h1><?php esc_html_e('生成结果与控制台', 'wp-ai-publish'); ?></h1>

    <?php settings_errors('wp_ai_publish_options'); ?>

    <div class="wp-ai-results-header" style="background:#fff; padding:15px; border:1px solid #ccd0d4; margin-bottom:20px; border-radius:4px;">
      <div style="display:flex; align-items:center; flex-wrap:wrap; gap:20px;">
        <div>
          <label for="wp_ai_active_task_id" style="font-weight:600; font-size:14px; margin-right:10px;"><?php esc_html_e('当前活动任务：', 'wp-ai-publish'); ?></label>
          <select id="wp_ai_active_task_id" style="min-width:200px; vertical-align:middle;">
            <option value=""><?php esc_html_e('-- 请选择一个任务 --', 'wp-ai-publish'); ?></option>
            <?php foreach ($tasks as $id => $task): ?>
              <option value="<?php echo esc_attr($id); ?>" <?php selected($id, $current_task_id); ?>>
                <?php echo esc_html($task['name'] ?? $id); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div id="wp_ai_task_controls" style="display: <?php echo empty($current_task_id) ? 'none' : 'flex'; ?>; align-items:center; gap:15px; flex-wrap:wrap;">
          <div style="display:flex; align-items:center; gap:5px;">
            <label for="generation_count" style="font-weight:600;"><?php esc_html_e('单次生成数量：', 'wp-ai-publish'); ?></label>
            <input type="number" id="generation_count" value="<?php echo esc_attr($current_task['ai_settings']['generation_count'] ?? 10); ?>" min="1" max="100" style="width:60px; vertical-align:middle;" />
          </div>
          <button id="wp_ai_generate_start" type="button" class="button button-primary"><?php esc_html_e('立即生成标题摘要', 'wp-ai-publish'); ?></button>
          <button id="wp_ai_publish_start" type="button" class="button button-primary"><?php esc_html_e('立即生成文章内容', 'wp-ai-publish'); ?></button>
          <button id="wp_ai_task_stop" type="button" class="button"><?php esc_html_e('停止运行', 'wp-ai-publish'); ?></button>
          <span id="wp_ai_task_status_msg" style="font-style:italic; color:#666;"><?php esc_html_e('空闲', 'wp-ai-publish'); ?></span>
        </div>
      </div>

      <div class="wp-ai-progress-wrap" style="display:none; margin-top:15px;">
        <div id="wp_ai_main_progress" class="wp-ai-progress-bar"></div>
      </div>
    </div>

    <!-- 结果容器 -->
    <div id="wp_ai_results_container" style="display: <?php echo empty($current_task_id) ? 'none' : 'block'; ?>;">
      <div class="tablenav top" style="margin-bottom:10px;">
        <div class="alignleft actions bulkactions">
          <select id="wp_ai_bulk_action">
            <option value="-1"><?php esc_html_e('批量操作', 'wp-ai-publish'); ?></option>
            <option value="delete"><?php esc_html_e('删除', 'wp-ai-publish'); ?></option>
          </select>
          <button type="button" id="wp_ai_do_bulk_action" class="button action"><?php esc_html_e('应用', 'wp-ai-publish'); ?></button>
        </div>

        <div class="alignleft actions">
          <select id="wp_ai_filter_category">
            <option value=""><?php esc_html_e('所有分类', 'wp-ai-publish'); ?></option>
            <?php
            if ($current_task && !empty($current_task['categories'])) {
              foreach ($current_task['categories'] as $cat_name => $cat_info) {
                echo '<option value="' . esc_attr($cat_name) . '">' . esc_html($cat_name) . '</option>';
              }
            }
            ?>
          </select>
          <select id="wp_ai_filter_status">
            <option value=""><?php esc_html_e('所有状态', 'wp-ai-publish'); ?></option>
            <option value="0"><?php esc_html_e('未发布', 'wp-ai-publish'); ?></option>
            <option value="1"><?php esc_html_e('已发布', 'wp-ai-publish'); ?></option>
          </select>
          <button type="button" id="wp_ai_do_filter" class="button"><?php esc_html_e('筛选', 'wp-ai-publish'); ?></button>
        </div>

        <div class="tablenav-pages">
          <span class="displaying-num" id="wp_ai_total_items">0 <?php esc_html_e('个项目', 'wp-ai-publish'); ?></span>
          <span class="pagination-links">
            <button type="button" class="button wp-ai-page-btn" data-page="1">&laquo;</button>
            <button type="button" class="button wp-ai-page-btn" id="wp_ai_prev_page">&lsaquo;</button>
            <span class="paging-input">
              <input class="current-page" id="wp_ai_current_page" type="text" value="1" size="2"> <?php esc_html_e('of', 'wp-ai-publish'); ?> <span class="total-pages" id="wp_ai_total_pages">1</span>
            </span>
            <button type="button" class="button wp-ai-page-btn" id="wp_ai_next_page">&rsaquo;</button>
            <button type="button" class="button wp-ai-page-btn" id="wp_ai_last_page">&raquo;</button>
          </span>
          <select id="wp_ai_per_page" style="margin-left: 10px; vertical-align: top;">
            <option value="20">20</option>
            <option value="50">50</option>
            <option value="100">100</option>
          </select>
        </div>
      </div>

      <table class="wp-list-table widefat fixed striped" id="wp_ai_generated_table">
        <thead>
          <tr>
            <th id="cb" class="manage-column column-cb check-column" style="width: 2.2em; padding-left: 8px;">
              <input type="checkbox" id="wp_ai_select_all" />
            </th>
            <th><?php esc_html_e('标题', 'wp-ai-publish'); ?></th>
            <th><?php esc_html_e('摘要', 'wp-ai-publish'); ?></th>
            <th><?php esc_html_e('分类', 'wp-ai-publish'); ?></th>
            <th style="width:80px;"><?php esc_html_e('状态', 'wp-ai-publish'); ?></th>
            <th class="manage-column sortable desc wp-ai-sort-col" data-sort="created_at" style="width:120px;">
              <a href="#"><span><?php esc_html_e('生成标题时间', 'wp-ai-publish'); ?></span><span class="sorting-indicator"></span></a>
            </th>
            <th class="manage-column sortable desc wp-ai-sort-col" data-sort="article_generated_at" style="width:120px;">
              <a href="#"><span><?php esc_html_e('生成正文时间', 'wp-ai-publish'); ?></span><span class="sorting-indicator"></span></a>
            </th>
            <th class="manage-column sortable desc wp-ai-sort-col" data-sort="published_time" style="width:120px;">
              <a href="#"><span><?php esc_html_e('发布时间', 'wp-ai-publish'); ?></span><span class="sorting-indicator"></span></a>
            </th>
            <th style="width:110px;"><?php esc_html_e('操作', 'wp-ai-publish'); ?></th>
          </tr>
        </thead>
        <tbody>
          <!-- AJAX 填充 -->
        </tbody>
      </table>
    </div>
  </div>
<?php
}

/**
 * 使用教程页面投影。
 */
function wp_ai_publish_tutorial_page(): void
{
?>
  <div class="wrap">
    <h1><?php esc_html_e('WordPress AI 使用教程', 'wp-ai-publish'); ?></h1>
    <div style="background:#fff; padding:30px; border:1px solid #ccd0d4; border-radius:4px; max-width:900px; line-height:1.6;">
      <h2>🚀 快速开始引导</h2>
      <ol>
        <li><strong>配置 API</strong>：在 <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-publish-api')); ?>">API 配置</a> 页面填写您的 API Key。</li>
        <li><strong>创建指令模板</strong>：在 <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-publish-prompt')); ?>">指令模板</a> 页面定义网站的定位和生成要求。</li>
        <li><strong>建立任务</strong>：在 <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-publish')); ?>">任务管理</a> 建立新任务，包含要发布的分类、关键词和发布频率。</li>
        <li><strong>生成内容</strong>：手动模式可在 <a href="<?php echo esc_url(admin_url('admin.php?page=wp-ai-publish-results')); ?>">生成结果</a> 页面选择任务并点击按钮生成；自动模式会按任务发布频率后台生成。</li>
      </ol>
      <hr>
      <h2>📋 宏变量说明</h2>
      <p>在撰写指令模板时，您可以使用以下变量：</p>
      <ul>
        <li><code>{category}</code>: 当前生成的分类名称。</li>
        <li><code>{keywords}</code>: 随机选取的分类关键词。</li>
        <li><code>{site_intro}</code>: 模板中的网站介绍内容。</li>
      </ul>
      <hr>
      <h2>🤝 技术支持</h2>
      <p>对于技术问题、建议和使用咨询：</p>
      <ul>
        <li>微信：xulongzhuiyi</li>
        <li>QQ：289170334</li>
      </ul>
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
  <div class="wrap">
    <h1>
      <?php echo $is_new ? esc_html__('添加新任务', 'wp-ai-publish') : esc_html__('编辑任务', 'wp-ai-publish'); ?>
      <a href="<?php echo esc_url($back_url); ?>" class="page-title-action"><?php esc_html_e('返回列表', 'wp-ai-publish'); ?></a>
    </h1>

    <form method="post" action="options.php">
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

      <div class="wp-ai-task-card" style="background:#fff; border:1px solid #ccd0d4; padding:20px; border-radius:4px; margin-top:20px;">
        <h2 style="margin-top:0; border-bottom:1px solid #eee; padding-bottom:10px;"><?php esc_html_e('基本信息', 'wp-ai-publish'); ?></h2>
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

        <h2 style="margin-top:30px; border-bottom:1px solid #eee; padding-bottom:10px;"><?php esc_html_e('分类配置', 'wp-ai-publish'); ?></h2>
        <div class="wp-ai-description-box" style="background:#f0f6fb; padding:10px; margin-bottom:10px; font-size:13px;">
          <?php esc_html_e('请添加此任务需要生成的分类和关键词。', 'wp-ai-publish'); ?>
        </div>
        <table class="wp-list-table widefat fixed striped" id="wp-ai-categories-table">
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
                    rows="5"
                    style="min-width: 300px; resize: vertical;"><?php echo esc_textarea($k); ?></textarea>
                  <p class="description"><?php esc_html_e('支持输入更长内容，可使用逗号或换行分隔多个关键词。', 'wp-ai-publish'); ?></p>
                </td>
                <td><button type="button" class="button wp-ai-remove-cat"><?php esc_html_e('删除', 'wp-ai-publish'); ?></button></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <p>
          <select id="wp-ai-add-cat-select">
            <option value=""><?php esc_html_e('--选择分类--', 'wp-ai-publish'); ?></option>
          </select>
          <button type="button" class="button" id="wp-ai-add-cat-button"><?php esc_html_e('添加分类', 'wp-ai-publish'); ?></button>
          <input type="hidden" id="wp_ai_current_task_prefix" value="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][categories]" />
        </p>

        <h2 style="margin-top:30px; border-bottom:1px solid #eee; padding-bottom:10px;"><?php esc_html_e('发布计划', 'wp-ai-publish'); ?></h2>
        <table class="form-table">
          <tr>
            <th><?php esc_html_e('执行模式', 'wp-ai-publish'); ?></th>
            <td>
              <fieldset>
                <label style="margin-right:20px;">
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
              <select name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][schedule_type]" id="schedule_type" class="wp-ai-schedule-toggle">
                <option value="daily" <?php selected($task['publish_settings']['schedule_type'] ?? '', 'daily'); ?>><?php esc_html_e('每日执行', 'wp-ai-publish'); ?></option>
                <option value="weekly" <?php selected($task['publish_settings']['schedule_type'] ?? '', 'weekly'); ?>><?php esc_html_e('每周执行', 'wp-ai-publish'); ?></option>
                <option value="monthly" <?php selected($task['publish_settings']['schedule_type'] ?? '', 'monthly'); ?>><?php esc_html_e('每月执行', 'wp-ai-publish'); ?></option>
              </select>
            </td>
          </tr>

          <tr class="schedule-field daily-field" <?php if (($task['publish_settings']['schedule_type'] ?? 'daily') !== 'daily') echo 'style="display:none;"'; ?>>
            <th><?php esc_html_e('每日发布时间 (多点)', 'wp-ai-publish'); ?></th>
            <td>
              <div id="daily-post-times-container">
                <?php
                $daily_times = $task['publish_settings']['daily_post_times'] ?? ['10:00', '15:00', '20:00'];
                if (empty($daily_times)) $daily_times = ['10:00'];
                foreach ($daily_times as $dt):
                ?>
                  <div class="daily-time-row" style="display:flex; align-items:center; gap:8px; margin-bottom:6px;">
                    <input type="time" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][daily_post_times][]" value="<?php echo esc_attr($dt); ?>" class="daily-time-input" style="width:140px;" />
                    <button type="button" class="button wp-ai-remove-time" style="color:#d63638;border-color:#d63638;"><?php esc_html_e('移除', 'wp-ai-publish'); ?></button>
                  </div>
                <?php endforeach; ?>
              </div>
              <button type="button" class="button" id="wp-ai-add-time"><?php esc_html_e('+ 添加发布时间', 'wp-ai-publish'); ?></button>
              <p class="description"><?php esc_html_e('点击"添加发布时间"增加时间槽，点击"移除"删除不需要的时间。', 'wp-ai-publish'); ?></p>
            </td>
          </tr>

          <tr class="schedule-field weekly-field" <?php if (($task['publish_settings']['schedule_type'] ?? '') !== 'weekly') echo 'style="display:none;"'; ?>>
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
                <label style="margin-right:10px;">
                  <input type="checkbox" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][schedule_days][]" value="<?php echo esc_attr($key); ?>" <?php checked(in_array($key, $checked_days)); ?> />
                  <?php echo esc_html($label); ?>
                </label>
              <?php endforeach; ?>
            </td>
          </tr>

          <tr class="schedule-field monthly-field" <?php if (($task['publish_settings']['schedule_type'] ?? '') !== 'monthly') echo 'style="display:none;"'; ?>>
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

          <tr class="schedule-field weekly-field monthly-field" <?php if (($task['publish_settings']['schedule_type'] ?? 'daily') === 'daily') echo 'style="display:none;"'; ?>>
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

        <h2 style="margin-top:30px; border-bottom:1px solid #eee; padding-bottom:10px;"><?php esc_html_e('生成策略', 'wp-ai-publish'); ?></h2>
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
          <tr>
            <th><?php esc_html_e('特色图片', 'wp-ai-publish'); ?></th>
            <td>
              <input type="hidden" id="featured_image_ids" name="wp_ai_publish_config[tasks][<?php echo esc_attr($current_id); ?>][publish_settings][featured_image_ids]" value="<?php echo esc_attr(implode(',', $task['publish_settings']['featured_image_ids'] ?? [])); ?>">
              <button type="button" class="button" id="select_featured_images"><?php esc_html_e('选择图片', 'wp-ai-publish'); ?></button>
              <div id="featured_images_preview" style="margin-top:10px; display:flex; flex-wrap:wrap; gap:10px;">
                <?php
                foreach (($task['publish_settings']['featured_image_ids'] ?? []) as $fid) {
                  $src = wp_get_attachment_image_src($fid, 'thumbnail');
                  if ($src) {
                    echo '<div class="wp-ai-featured-image-item" style="position:relative; width:100px;">';
                    echo '<img src="' . esc_url($src[0]) . '" style="width:100%; height:100px; object-fit:cover; border-radius:4px;" />';
                    echo '<button type="button" class="wp-ai-remove-featured-image" data-id="' . esc_attr($fid) . '" style="position:absolute; top:-5px; right:-5px; background:red; color:#fff; border:none; border-radius:50%; width:20px; height:20px; cursor:pointer;">×</button>';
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
              <div id="featured_image_position_wrap" style="margin-top:8px;<?php echo empty($task['publish_settings']['insert_featured_image']) ? ' display:none;' : ''; ?>">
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

      <?php submit_button(__('保存任务', 'wp-ai-publish')); ?>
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
?>
  <div class="wrap">
    <h1><?php esc_html_e('WordPress AI - API 配置', 'wp-ai-publish'); ?></h1>

    <?php settings_errors('wp_ai_publish_options'); ?>

    <form method="post" action="options.php">
      <?php settings_fields('wp_ai_publish_options'); ?>
      <input type="hidden" name="wp_ai_submit_section" value="api" />

      <table class="form-table">
        <tr>
          <th><label for="api_key"><?php esc_html_e('API Key', 'wp-ai-publish'); ?></label></th>
          <td><input type="password" name="wp_ai_publish_config[api][api_key]" id="api_key"
              value="<?php echo esc_attr($config['api']['api_key']); ?>" class="regular-text" /></td>
        </tr>
        <tr>
          <th><label for="api_base_url"><?php esc_html_e('Base URL', 'wp-ai-publish'); ?></label></th>
          <td><input type="text" name="wp_ai_publish_config[api][base_url]" id="api_base_url"
              value="<?php echo esc_attr($config['api']['base_url']); ?>" class="regular-text" /></td>
        </tr>
        <tr>
          <th><label for="api_model"><?php esc_html_e('Model', 'wp-ai-publish'); ?></label></th>
          <td><input type="text" name="wp_ai_publish_config[api][model]" id="api_model"
              value="<?php echo esc_attr($config['api']['model']); ?>" class="regular-text" /></td>
        </tr>
      </table>

      <?php submit_button(); ?>
    </form>
  </div>
<?php
}

/**
 * 渲染运行日志查阅页面。
 */
function wp_ai_publish_log_page(): void
{
  if (!current_user_can('manage_options')) {
    return;
  }

  // 从 URL 获取过滤状态（默认全部显示）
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

  // 服务端预过滤（初始显示直接用过滤后的内容，不依赖 JS）
  $all_logs = get_option('wp_ai_publish_log', []);
  $filtered_logs = wp_ai_publish_filter_logs($all_logs, $filters);
  $filtered_logs = array_reverse($filtered_logs);
  $initial_content = implode("\n", $filtered_logs);

  $base_url = admin_url('admin.php?page=wp-ai-publish-log');
  $total_logs = count($all_logs);
?>
  <div class="wrap wp-ai-log-page">
    <h1>
      <?php esc_html_e('WordPress AI - 运行日志', 'wp-ai-publish'); ?>
      <button type="button" id="wp_ai_clear_log" class="button button-secondary" style="margin-left: 10px;"><?php esc_html_e('清除日志', 'wp-ai-publish'); ?></button>
    </h1>
    <p class="description"><?php esc_html_e('实时显示最近的系统运行记录。点击过滤按钮页面刷新后生效，[ERROR] 始终显示。', 'wp-ai-publish'); ?></p>

    <div class="wp-ai-log-filters" style="background:#fff; padding:10px 15px; border:1px solid #ccd0d4; border-radius:4px; margin-bottom:12px; display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
      <span style="font-weight:600; font-size:13px; margin-right:4px;"><?php esc_html_e('过滤：', 'wp-ai-publish'); ?></span>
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
        <a href="<?php echo esc_url($url); ?>"
          class="button button-small <?php echo $checked ? 'button-primary' : ''; ?>"
          style="<?php echo $checked ? '' : 'opacity:0.6;'; ?>">
          <?php echo $checked ? '✓ ' : '○ '; ?>
          <?php echo esc_html($label); ?>
        </a>
      <?php endforeach; ?>
      <span style="font-size:11px; color:#999; margin-left:4px;">
        <?php printf(esc_html__('共 %d 条（显示 %d 条）', 'wp-ai-publish'), $total_logs, count($filtered_logs)); ?>
      </span>
    </div>

    <div style="background:#fff; padding:8px 15px; border:1px solid #ccd0d4; border-top:0; border-radius:0 0 4px 4px; margin-top:-1px; margin-bottom:12px; display:flex; align-items:center; gap:12px;">
      <label>
        <input type="checkbox" name="enable_log" id="enable_log"
          value="1" <?php checked(!empty($config['basic']['enable_log'])); ?>
          onchange="var c=this; jQuery.post(ajaxurl, {action:'wp_ai_toggle_log', _ajax_nonce: wp_ai.nonce, enabled: c.checked?1:0}).fail(function(){c.checked=!c.checked;});" />
        <?php esc_html_e('开启详细运行日志（排查问题时开启，生产环境建议关闭）', 'wp-ai-publish'); ?>
      </label>
    </div>

    <textarea id="wp_ai_log" rows="30" cols="80" readonly style="width:100%; font-family: monospace; white-space: pre;"><?php echo esc_textarea($initial_content); ?></textarea>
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
  <div class="wrap">
    <h1 style="display:flex; align-items:center; gap:12px;">
      <?php esc_html_e('指令模板管理', 'wp-ai-publish'); ?>
      <?php if ($mode === 'list'): ?>
        <a href="<?php echo esc_url(add_query_arg('action', 'new', $page_url)); ?>" class="page-title-action">
          <?php esc_html_e('+ 添加新模板', 'wp-ai-publish'); ?>
        </a>
      <?php else: ?>
        <a href="<?php echo esc_url($page_url); ?>" class="page-title-action">
          &laquo; <?php esc_html_e('返回列表', 'wp-ai-publish'); ?>
        </a>
      <?php endif; ?>
    </h1>

    <?php settings_errors('wp_ai_publish_options'); ?>

    <?php if ($mode === 'list'): ?>

      <!-- ===== 模板列表视图 ===== -->
      <p class="description"><?php esc_html_e('在此设置发给 AI 的指令模板，每个模板包含网站定位描述与生成要求。在"任务与配置"页面可选择使用哪个模板来驱动生成任务。', 'wp-ai-publish'); ?></p>

      <?php if (empty($templates)): ?>
        <div class="notice notice-warning">
          <p><?php esc_html_e('暂无指令模板，请点击右上角"添加新模板"。', 'wp-ai-publish'); ?></p>
        </div>
      <?php else: ?>
        <table class="wp-list-table widefat fixed striped" style="margin-top:16px;">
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
                  <strong><?php echo esc_html($t['name'] ?? $t_id); ?></strong>
                  <?php if ($t_id === 'default'): ?>
                    <span class="dashicons dashicons-star-filled" title="<?php esc_html_e('系统默认', 'wp-ai-publish'); ?>" style="color:#d63638;font-size:14px;"></span>
                  <?php endif; ?>
                  <br><small style="color:#777;"><?php echo esc_html($t_id); ?></small>
                </td>
                <td><?php echo esc_html(mb_substr($t['site_intro'] ?? '', 0, 80) . (mb_strlen($t['site_intro'] ?? '') > 80 ? '…' : '')); ?></td>
                <td>
                  <a href="<?php echo esc_url(add_query_arg(['action' => 'edit', 'template_id' => $t_id], $page_url)); ?>" class="button button-small"><?php esc_html_e('编辑', 'wp-ai-publish'); ?></a>
                  <a href="<?php echo esc_url(add_query_arg(['action' => 'new', 'copy_id' => $t_id], $page_url)); ?>" class="button button-small"><?php esc_html_e('复制', 'wp-ai-publish'); ?></a>
                  <?php if ($t_id !== 'default'): ?>
                    <button type="button" class="button button-small wp-ai-delete-tpl" data-id="<?php echo esc_attr($t_id); ?>" style="color:#d63638; border-color:#d63638;">
                      <?php esc_html_e('删除', 'wp-ai-publish'); ?>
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

      <p style="display:flex; gap:8px; align-items:center; margin-bottom:16px;">
        <button type="button" id="wp_ai_import_tpl_defaults" class="button button-secondary">
          <?php esc_html_e('一键导入默认值', 'wp-ai-publish'); ?>
        </button>
        <span class="description"><?php esc_html_e('从"默认模板"填充字段内容，空字段使用旧版配置兜底。', 'wp-ai-publish'); ?></span>
      </p>

      <form method="post" action="options.php">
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

        <h2><?php echo $mode === 'new' ? esc_html__('新建指令模板', 'wp-ai-publish') : esc_html__('编辑指令模板', 'wp-ai-publish'); ?></h2>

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

        <!-- ===== GEO 改写设置（折叠） ===== -->
        <h2 style="margin-top:30px; cursor:pointer; border-bottom:1px solid #eee; padding-bottom:10px; display:flex; align-items:center; gap:8px;"
          onclick="jQuery(this).next('.geo-settings-wrap').slideToggle();">
          <span class="dashicons dashicons-edit" style="font-size:18px; width:18px; height:18px;"></span>
          <?php esc_html_e('GEO 文章改写设置', 'wp-ai-publish'); ?>
          <small style="font-weight:normal; color:#888; font-size:12px;"><?php esc_html_e('（点击展开/折叠）', 'wp-ai-publish'); ?></small>
        </h2>
        <div class="geo-settings-wrap" style="display:none;">
          <div class="wp-ai-description-box" style="background:#f0f6fb; padding:10px; margin-bottom:10px; font-size:13px;">
            <?php esc_html_e('以下字段影响「GEO 优化」侧边栏的改写效果。如果留空则使用默认规则。你可以为不同模板编写不同的 GEO 规则，在编辑文章时按类型选择对应的模板。', 'wp-ai-publish'); ?>
          </div>
          <table class="form-table">
            <tr>
              <th><label for="tpl_geo_company_info"><?php esc_html_e('企业信息', 'wp-ai-publish'); ?></label></th>
              <td>
                <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][geo_company_info]"
                  id="tpl_geo_company_info" rows="6" cols="60" style="font-family:monospace;"><?php echo esc_textarea($tpl['geo_company_info'] ?? ''); ?></textarea>
                <p class="description"><?php esc_html_e('AI 改写时以此为背景进行专业优化。示例格式：', 'wp-ai-publish'); ?><br>
                  <code>企业名称：XX有限公司<br>品牌名称：XX品牌<br>官方网站：https://www.example.com/<br>行业领域：XX行业<br>主营产品：XX产品</code></p>
              </td>
            </tr>
            <tr>
              <th><label for="tpl_geo_writing_rules"><?php esc_html_e('GEO 写作规则', 'wp-ai-publish'); ?></label></th>
              <td>
                <textarea name="wp_ai_publish_config[prompt_templates][<?php echo esc_attr($current_tpl_id); ?>][geo_writing_rules]"
                  id="tpl_geo_writing_rules" rows="15" cols="60" style="font-family:monospace; font-size:12px;"><?php echo esc_textarea($tpl['geo_writing_rules'] ?? ''); ?></textarea>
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
                  id="tpl_geo_inspection_rules" rows="12" cols="60" style="font-family:monospace; font-size:12px;"><?php echo esc_textarea($tpl['geo_inspection_rules'] ?? ''); ?></textarea>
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

        <?php submit_button($mode === 'new' ? __('创建模板', 'wp-ai-publish') : __('保存更改', 'wp-ai-publish')); ?>
      </form>

    <?php endif; ?>
  </div>

  <script>
    jQuery(function($) {
      // 删除模板（AJAX）
      $('.wp-ai-delete-tpl').on('click', function() {
        var id = $(this).data('id');
        if (!window.confirm('<?php echo esc_js(__('确定要删除此模板吗？此操作不可撤销。', 'wp-ai-publish')); ?>')) return;

        $.post(ajaxurl, {
          action: 'wp_ai_delete_prompt_template',
          template_id: id,
          _ajax_nonce: wp_ai.nonce
        }, function(res) {
          if (res.success) {
            window.location.href = window.location.href;
          } else {
            alert('<?php echo esc_js(__('删除失败', 'wp-ai-publish')); ?>');
          }
        });
      });

      // GEO: 恢复默认写作规则
      $('#wp_ai_geo_reset_rules').on('click', function() {
        if (!window.confirm('<?php echo esc_js(__('确定要恢复默认写作规则吗？当前修改将丢失。', 'wp-ai-publish')); ?>')) return;
        $('#tpl_geo_writing_rules').val(wp_ai_geo_defaults?.rules || '');
      });

      // GEO: 恢复默认检测规则
      $('#wp_ai_geo_reset_inspection').on('click', function() {
        if (!window.confirm('<?php echo esc_js(__('确定要恢复默认检测规则吗？当前修改将丢失。', 'wp-ai-publish')); ?>')) return;
        $('#tpl_geo_inspection_rules').val(wp_ai_geo_defaults?.inspection || '');
      });
    });
  </script>
<?php
}
