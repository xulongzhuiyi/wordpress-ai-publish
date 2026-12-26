<?php

/*
Plugin Name:       WordPress AI Publish
Plugin URI:        https://www.xu-long.com/
Description:       使用 DeepSeek 等AI 生成文章、GEO 改写与质量检测、多指令模板，并自动发布的 AI 工具。
Version:           3.8.1
Author:            XuLong
Author URI:        https://www.xu-long.com
License:           GPL v2 or later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html
Text Domain:       wp-ai-publish
Domain Path:       /languages
Requires at least: 6.0
Tested up to:      6.7
Requires PHP:      7.4
Update URI:        https://update.xu-long.com/plugins/wordpress-ai-publish.json
Last Updated:      2026-07-16
Changelog:         优化：GEO Prompt 规则升级，消除硬性要求与编造风险
Detail Description: <h3>功能特性</h3>\n<ul>\n<li>使用 DeepSeek 等AI 生成文章标题、摘要、正文并自动发布。</li>\n<li>GEO 文章改写 — Gutenberg 中对草稿进行 AI 优化重写，支持多指令模板。</li>\n<li>GEO 文章质量检测 — AI 多维度评分（内容、结构、数据、SEO、AI可引用性），带改进建议。</li>\n<li>多指令模板 — 可为不同文章类型配置独立的写作规则、企业信息与检测标准。</li>\n<li>JSON 结构化输出 — AI 返回标题+标签+正文，自动更新 WordPress 对应字段。</li>\n<li>日志过滤 — 按模块类型（GEO/核心/定时/配置/界面）过滤运行日志。</li>\n</ul>
Version History:   <h4>v3.8.1-2026-07-16</h4>\n<ul>\n<li>优化：GEO 写作规则升级，消除「必须包含」「越多越好」等硬性要求，降低 AI 编造风险</li>\n<li>优化：文章结构从「严格按此顺序」改为「参考顺序，可根据类型灵活调整」</li>\n<li>优化：内容要求增加禁止大篇幅背景铺垫、禁止重复解释同一观点</li>\n<li>优化：企业信息植入增加无型号时的兜底写法（与工程经验/工艺建议绑定）</li>\n<li>优化：升级防编造规则，语气从「避免」升级为「禁止」</li>\n<li>优化：图片引用增加图文关联要求，不得孤立插入图片</li>\n<li>优化：指令模板示例中去除具体公司名，保持通用性</li>\n<li>修复：写作规则与补充要求分离为独立文本框，便于分别管理</li>\n</ul>\n<h4>v3.8.0-2026-07-15</h4>\n<ul>\n<li>新增：GEO 文章改写功能（Gutenberg 侧边栏），支持多指令模板、企业信息配置</li>\n<li>新增：GEO 文章质量检测评分功能，多维度 AI 评分与改进建议</li>\n<li>新增：目标语言控制，支持 23 种语言的内容生成与改写</li>\n<li>新增：日志过滤功能，按模块类型（GEO/核心/定时/配置/界面）过滤运行日志</li>\n<li>优化：指令模板增加 GEO 写作规则、检测评分规则字段</li>\n<li>优化：日志开关移至运行日志页面，AJAX 即时切换</li>\n<li>修复：改写结果 JSON 结构化输出（标题+标签+正文），自动更新 WordPress 字段</li>\n</ul>
*/

/**
 * ============================================================
 * 主入口文件 (Plugin Bootstrap)
 * ============================================================
 *
 * 职责：
 * - 安全检查（防止直接访问）
 * - 按依赖顺序 require_once 所有功能模块
 * - 注册插件激活/停用钩子
 *
 * 模块加载顺序（依赖由低到高）：
 * 1. config.php               — 配置管理（无依赖，含 WP_AI_DEBUG 常量）
 * 2. task-status.php          — 任务状态与日志（依赖 config.php 中的 WP_AI_DEBUG）
 * 3. db-entries.php           — 数据库 CRUD（依赖 task-status.php）
 * 4. class-ai-publisher-core.php — AI 核心引擎（依赖以上全部）
 * 5. ajax-handlers.php        — AJAX 路由层（依赖以上全部）
 * 6. admin-menu.php           — 后台菜单与设置页面（依赖 config.php）
 *
 * ⚠️ DEBUG 模式控制：
 * 在此文件顶部或 wp-config.php 中定义：
 * define('WP_AI_DEBUG', true);   // 开启详细日志
 * define('WP_AI_DEBUG', false);  // 只记录错误（生产环境默认值）
 * 默认值在 includes/config.php 中设置为 false。
 * ============================================================
 */

if (!defined('ABSPATH')) {
  exit; // 防止直接访问
}

// ---------------------------------------------------------------------------
// 插件常量定义
// ---------------------------------------------------------------------------

define('WP_AI_PUBLISH_FILE', __FILE__);

// ---------------------------------------------------------------------------
// 模块加载（严格按依赖顺序）
// ---------------------------------------------------------------------------

$wp_ai_includes = plugin_dir_path(WP_AI_PUBLISH_FILE) . 'includes/';

require_once $wp_ai_includes . 'config.php';               // [1] 配置管理 + WP_AI_DEBUG
require_once $wp_ai_includes . 'task-status.php';           // [2] 任务状态与日志
require_once $wp_ai_includes . 'db-entries.php';            // [3] 数据库 CRUD
require_once $wp_ai_includes . 'class-ai-publisher-core.php'; // [4] AI 核心引擎
require_once $wp_ai_includes . 'ajax-handlers.php';          // [5] AJAX 处理
require_once $wp_ai_includes . 'class-geo-rewrite.php';      // [6] GEO 文章改写引擎
require_once $wp_ai_includes . 'geo-ajax-handlers.php';      // [7] GEO 改写 AJAX 路由
require_once $wp_ai_includes . 'admin-menu.php';             // [8] 后台界面

// ---------------------------------------------------------------------------
// 在线升级模块（includes/auto-updater.php 为通用升级组件，独立维护，不修改）
// ---------------------------------------------------------------------------

if (!class_exists('Zhuiyi_Auto_Updater')) {
    require_once $wp_ai_includes . 'auto-updater.php';
}

if (class_exists('Zhuiyi_Auto_Updater')) {
    new Zhuiyi_Auto_Updater([
        'plugin_file'       => WP_AI_PUBLISH_FILE,
        'menu_parent'       => 'wp-ai-publish',
        'menu_title'        => '检查更新',
    ]);
}

// ---------------------------------------------------------------------------
// 激活 / 停用钩子
// ---------------------------------------------------------------------------

register_activation_hook(WP_AI_PUBLISH_FILE, 'wp_ai_publish_activate');
register_deactivation_hook(WP_AI_PUBLISH_FILE, 'wp_ai_publish_deactivate');

// 定时任务钩子
add_action('wp_ai_cron_hook', 'wp_ai_publish_cron_handler');
add_filter('cron_schedules', 'wp_ai_publish_register_cron_schedules');

// 后台初始化时检查数据库更新
add_action('admin_init', 'wp_ai_publish_check_db_update');

/**
 * 注册自定义 Cron 时间间隔
 */
function wp_ai_publish_register_cron_schedules(array $schedules): array
{
  if (!isset($schedules['wp_ai_every_minute'])) {
    $schedules['wp_ai_every_minute'] = [
      'interval' => MINUTE_IN_SECONDS,
      'display'  => __('每分钟检查一次', 'wp-ai-publish'),
    ];
  }

  return $schedules;
}

/**
 * 确保定时任务已排程
 */
function wp_ai_publish_ensure_cron_schedule(): void
{
  $event = wp_get_scheduled_event('wp_ai_cron_hook');

  if ($event && $event->schedule === 'wp_ai_every_minute') {
    return;
  }

  if ($event) {
    wp_clear_scheduled_hook('wp_ai_cron_hook');
  }

  wp_schedule_event(time() + MINUTE_IN_SECONDS, 'wp_ai_every_minute', 'wp_ai_cron_hook');
}

/**
 * 返回当前时间是否命中任务计划，并给出用于去重的时间槽 ID。
 *
 * @param  array<string, mixed> $settings 任务发布配置
 * @param  int                  $now      当前站点时间戳
 * @return string|false 命中时返回 slot key，未命中返回 false
 */
function wp_ai_publish_get_current_schedule_slot(array $settings, int $now = 0): string|false
{
  $type = $settings['schedule_type'] ?? 'daily';
  // 使用 current_time() 而非 date($format, $now) 以尊重 WordPress 时区设置
  $current_hour_min = current_time('H:i');

  if ($type === 'daily') {
    $times = $settings['daily_post_times'] ?? [];
    foreach ((array) $times as $time) {
      if (trim((string) $time) === $current_hour_min) {
        return 'daily:' . current_time('Y-m-d H:i');
      }
    }
    return false;
  }

  $time = trim((string) ($settings['schedule_time'] ?? '10:00'));
  if ($current_hour_min !== $time) {
    return false;
  }

  if ($type === 'weekly') {
    $days = array_map('strtolower', (array) ($settings['schedule_days'] ?? []));
    $current_day_name = strtolower(current_time('D'));
    return in_array($current_day_name, $days, true) ? 'weekly:' . current_time('Y-m-d H:i') : false;
  }

  if ($type === 'monthly') {
    $days = array_map('strval', (array) ($settings['schedule_days'] ?? []));
    $current_day_num = current_time('j');
    return in_array((string) $current_day_num, $days, true) ? 'monthly:' . current_time('Y-m-d H:i') : false;
  }

  return false;
}

/**
 * 后台批量生成标题/摘要并写入数据库，供自动模式调用。
 *
 * @param  string $task_id 任务 ID
 * @param  int    $count   单次生成数量
 * @return array{saved: int, stopped: bool}
 */
function wp_ai_publish_generate_entries_for_task(string $task_id, int $count): array
{
  @set_time_limit(0);

  $config = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  if (empty($config['api']['api_key'])) {
    wp_ai_publish_log("[ERROR][cron] 任务 {$task_id} 自动生成失败：API Key 未配置");
    return ['saved' => 0, 'stopped' => false];
  }

  $count = max(1, $count);
  $publisher = new WP_AI_Publisher_Core($task_id);
  $task_config = $publisher->get_task_config();
  $categories = $task_config['categories'] ?? [];
  $ai_generated_titles = wp_ai_db_get_all_titles($task_id);
  $distribution = $publisher->distribute_count_by_category($count);
  $batch_size = max(1, intval($config['content']['batch_size'] ?? 5));
  $max_retry = max(0, intval($config['content']['max_retry_count'] ?? 3));

  wp_ai_set_task_status('generate', [
    'running' => true,
    'stopped' => false,
    'total'   => $count,
    'done'    => 0,
    'message' => __('自动生成标题摘要已开始。', 'wp-ai-publish'),
  ], $task_id);

  $saved_total = 0;
  $processed_total = 0;

  foreach ($distribution as $cat_name => $target) {
    if ($target <= 0) {
      continue;
    }

    $status = wp_ai_get_task_status('generate', $task_id);
    if (!empty($status['stopped'])) {
      wp_ai_set_task_status('generate', [
        'running' => false,
        'message' => __('自动生成已被用户停止。', 'wp-ai-publish'),
      ], $task_id);
      return ['saved' => $saved_total, 'stopped' => true];
    }

    $cat_info = $categories[$cat_name] ?? [];
    $term = get_term_by('name', $cat_name, 'category');
    $cat_id = $term ? (int) $term->term_id : intval($cat_info['id'] ?? 0);
    $keywords = (array) ($cat_info['keywords'] ?? []);
    $topic = implode(', ', $keywords);
    if ($topic === '') {
      $topic = (string) $cat_name;
    }

    // 分类不存在时记录警告（为后续邮件提醒提供数据）
    if (!$term && $cat_id <= 0) {
      wp_ai_publish_log(
        "[WARNING] 任务 \"{$task_id}\" 的分类 \"{$cat_name}\" 在 WordPress 中已不存在，"
          . '生成的内容将无法正确分配分类，请在任务设置中更新或删除此分类。'
      );
    } elseif (!$term && $cat_id > 0) {
      $stale_term = term_exists((int) $cat_id, 'category');
      if (!$stale_term) {
        wp_ai_publish_log(
          "[WARNING] 任务 \"{$task_id}\" 的分类 \"{$cat_name}\"（ID: {$cat_id}）在 WordPress 中已不存在，"
            . '生成的内容将无法正确分配分类，请在任务设置中更新或删除此分类。'
        );
      }
    }

    $existing_titles = $ai_generated_titles;
    if ($cat_id > 0) {
      $posts_in_cat = get_posts(['category' => $cat_id, 'numberposts' => -1]);
      foreach ($posts_in_cat as $post) {
        $existing_titles[] = is_object($post) ? $post->post_title : (string) $post;
      }
    }
    $existing_titles = array_unique(array_filter($existing_titles, 'is_scalar'));

    $generated = 0;
    $retry = 0;
    $excluded_titles = [];

    while ($generated < $target && $retry <= $max_retry) {
      $status = wp_ai_get_task_status('generate', $task_id);
      if (!empty($status['stopped'])) {
        wp_ai_set_task_status('generate', [
          'running' => false,
          'message' => __('自动生成已被用户停止。', 'wp-ai-publish'),
        ], $task_id);
        return ['saved' => $saved_total, 'stopped' => true];
      }

      $need = $target - $generated;
      $current_batch = min($need, $batch_size);
      $prompt = $publisher->build_prompt_batch($topic, $current_batch, $excluded_titles);
      $raw = $publisher->call_api(
        $prompt,
        floatval($config['content']['title_temperature'] ?? 0.8),
        intval($config['content']['title_max_tokens'] ?? 4000)
      );

      if (!$raw) {
        wp_ai_publish_log("[ERROR][cron] 任务 {$task_id} 分类 {$cat_name} 标题摘要 API 调用失败");
        $retry++;
        continue;
      }

      $items = $publisher->extract_json_array($raw);
      if (empty($items)) {
        wp_ai_publish_log("[ERROR][cron] 任务 {$task_id} 分类 {$cat_name} 标题摘要 JSON 解析失败");
        $retry++;
        continue;
      }

      $saved_batch = 0;
      $duplicates_in_batch = [];

      foreach ($items as $item) {
        if ($generated >= $target) {
          break;
        }

        $title = trim((string) ($item['title'] ?? ''));
        if ($title === '') {
          continue;
        }

        if (in_array($title, $existing_titles, true)) {
          $duplicates_in_batch[] = $title;
          continue;
        }

        $existing_titles[] = $title;
        $ai_generated_titles[] = $title;
        $summary = trim((string) ($item['summary'] ?? ''));
        $tags_json = !empty($item['tags']) ? wp_json_encode($item['tags']) : '';

        $insert_id = wp_ai_db_insert_generated([
          'task_id'       => $task_id,
          'title'         => $title,
          'summary'       => $summary,
          'tags'          => $tags_json,
          'category_name' => $cat_name,
          'category_id'   => $cat_id,
        ]);

        if ($insert_id > 0) {
          $saved_batch++;
          $generated++;
          $saved_total++;
        }

        $processed_total++;
        wp_ai_set_task_status('generate', [
          'running' => true,
          'total'   => $count,
          'done'    => min($processed_total, $count),
          'message' => __('自动生成标题摘要进行中。', 'wp-ai-publish'),
        ], $task_id);
      }

      if ($saved_batch > 0) {
        $retry = 0;
      } elseif (!empty($duplicates_in_batch)) {
        $retry++;
        $excluded_titles = array_unique(array_merge($excluded_titles, $duplicates_in_batch));
      } else {
        $retry++;
      }

      sleep(1);
    }
  }

  wp_ai_set_task_status('generate', [
    'running' => false,
    'stopped' => false,
    'total'   => $count,
    'done'    => min($count, max($processed_total, $saved_total)),
    'message' => __('自动生成标题摘要完成。', 'wp-ai-publish'),
  ], $task_id);

  wp_ai_publish_log("[CRON] 任务 {$task_id} 自动生成标题摘要完成，保存 {$saved_total} 条");
  return ['saved' => $saved_total, 'stopped' => false];
}

/**
 * 执行单个自动任务：先生成标题摘要，再生成文章正文并创建文章。
 *
 * @param string               $task_id 任务 ID
 * @param array<string, mixed> $task    任务配置
 * @return void
 */
function wp_ai_publish_run_automatic_task(string $task_id, array $task): void
{
  $count = max(1, intval($task['ai_settings']['generation_count'] ?? 1));
  $generate_result = wp_ai_publish_generate_entries_for_task($task_id, $count);

  if (!empty($generate_result['stopped'])) {
    wp_ai_publish_log("[CRON] 任务 {$task_id} 自动流程在标题摘要阶段被停止");
    return;
  }

  $entries = wp_ai_db_get_entries_paginated(1, $count, [
    'task_id' => $task_id,
    'status'  => '0',
    'orderby' => 'created_at',
    'order'   => 'ASC',
  ]);

  if (empty($entries)) {
    wp_ai_publish_log("[CRON] 任务 {$task_id} 没有可生成正文的未发布条目");
    return;
  }

  $publisher = new WP_AI_Publisher_Core($task_id);
  $result = $publisher->publish_entries($entries, $count);
  wp_ai_publish_log("[CRON] 任务 {$task_id} 自动生成文章完成，本次处理 {$result['count']} 篇");
}

/**
 * 检查数据库版本并在必要时执行表结构更新。
 *
 * @return void
 */
function wp_ai_publish_check_db_update(): void
{
  global $wpdb;
  $table_name = $wpdb->prefix . 'ai_publish_entries';

  // 1. 强制检查列是否存在（比 dbDelta 更可靠）
  $column_exists = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s AND COLUMN_NAME = %s",
    DB_NAME,
    $table_name,
    'task_id'
  ));

  if (empty($column_exists)) {
    $wpdb->query("ALTER TABLE {$table_name} ADD COLUMN task_id varchar(50) DEFAULT 'default' NOT NULL");
    $wpdb->query("UPDATE {$table_name} SET task_id = 'default' WHERE task_id IS NULL OR task_id = ''");
    wp_ai_publish_log('[DEBUG][db] 强制添加 task_id 列并初始化默认值');
  }

  // 2. 处理版本逻辑
  $current_version = get_option('wp_ai_publish_db_version', '1.0');
  if ($current_version !== '1.2') {
    wp_ai_db_create_table(); // 执行标准 dbDelta
    update_option('wp_ai_publish_db_version', '1.2');
  }
  wp_ai_publish_ensure_cron_schedule();
}

/**
 * 插件激活回调：建表 + 初始化默认配置。
 *
 * @return void
 */
function wp_ai_publish_activate(): void
{
  wp_ai_db_create_table();

  if (!get_option('wp_ai_publish_config')) {
    update_option('wp_ai_publish_config', wp_ai_publish_default_config());
  }

  wp_ai_publish_ensure_cron_schedule();

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][bootstrap] 插件激活完成');
  }
}

/**
 * 插件停用回调（清理定时任务）。
 *
 * @return void
 */
function wp_ai_publish_deactivate(): void
{
  // 清理定时任务
  wp_clear_scheduled_hook('wp_ai_cron_hook');
}

/**
 * 定时任务处理器：遍历所有任务并检查是否需要执行。
 *
 * 对于每日任务使用 >= 时间比较，确保即使没有精确到分钟的
 * 页面访问，任务也不会被跳过（首次访问时自动补执行）。
 */
function wp_ai_publish_cron_handler(): void
{
  wp_ai_publish_log('[CRON] 定时任务开始执行');
  $config = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  $tasks = $config['tasks'] ?? [];

  if (empty($tasks)) {
    wp_ai_publish_log('[CRON] 没有配置任何任务，跳过');
    return;
  }

  $any_auto = false;

  foreach ($tasks as $id => $task) {
    $settings = $task['publish_settings'] ?? [];

    // 暂停检查
    if (!empty($settings['paused'])) {
      wp_ai_publish_log("[CRON] 任务 {$id} 已暂停，跳过");
      continue;
    }

    // 生效时间范围检查
    $current_dt = current_time('Y-m-d H:i');
    $start = $settings['schedule_start'] ?? '';
    $end   = $settings['schedule_end'] ?? '';
    if ($start && $current_dt < $start) {
      wp_ai_publish_log("[CRON] 任务 {$id} 当前时间 {$current_dt} 早于生效开始时间 {$start}，跳过");
      continue;
    }
    if ($end && $current_dt > $end) {
      wp_ai_publish_log("[CRON] 任务 {$id} 当前时间 {$current_dt} 晚于生效结束时间 {$end}，跳过");
      continue;
    }

    if (($settings['execution_mode'] ?? 'manual') !== 'auto') {
      continue;
    }
    $any_auto = true;

    $safe_id = sanitize_key($id);
    $type = $settings['schedule_type'] ?? 'daily';
    $current_time_str = current_time('H:i');
    $last_slot_key = 'wp_ai_publish_task_last_auto_slot_' . $safe_id;
    $slot = false;

    // ------------------------------------------------------------------
    // 每日任务：同日之内 >= 时间比较 + JSON 数组去重
    // 即使错过精确分钟，当天首次访问时自动补执行。
    // ------------------------------------------------------------------
    if ($type === 'daily') {
      $times = $settings['daily_post_times'] ?? [];
      $raw = get_option($last_slot_key, '[]');
      $processed = json_decode($raw, true);
      if (!is_array($processed)) {
        $processed = is_string($raw) && $raw !== '' ? [$raw] : [];
      }

      foreach ((array) $times as $time) {
        $time = trim((string) $time);
        if ($time === '' || $current_time_str < $time) {
          continue;
        }
        $candidate = 'daily:' . current_time('Y-m-d') . ' ' . $time;
        if (in_array($candidate, $processed, true)) {
          continue;
        }
        $slot = $candidate;
        $processed[] = $slot;
        // 只保留今天的记录，旧的自动过期
        $today = current_time('Y-m-d');
        $processed = array_values(array_filter($processed, function ($s) use ($today) {
          return strpos($s, $today) !== false;
        }));
        $processed = array_slice($processed, -30);
        update_option($last_slot_key, wp_json_encode($processed), false);
        break;
      }

    // ------------------------------------------------------------------
    // 每周任务：当天 >= 时间比较 + JSON 数组去重（跨周自动过期）
    // ------------------------------------------------------------------
    } elseif ($type === 'weekly') {
      $days = array_map('strtolower', (array) ($settings['schedule_days'] ?? []));
      $schedule_time = trim((string) ($settings['schedule_time'] ?? '10:00'));
      $current_day_name = strtolower(current_time('D'));

      if (in_array($current_day_name, $days, true) && $current_time_str >= $schedule_time) {
        $iso_week = current_time('o-W'); // e.g. "2026-20"
        $candidate = 'weekly:' . $iso_week . '-' . $current_day_name . ' ' . $schedule_time;

        $raw = get_option($last_slot_key, '[]');
        $processed = json_decode($raw, true);
        if (!is_array($processed)) {
          $processed = is_string($raw) && $raw !== '' ? [$raw] : [];
        }

        if (!in_array($candidate, $processed, true)) {
          $slot = $candidate;
          $processed[] = $slot;
          $processed = array_slice($processed, -30);
          update_option($last_slot_key, wp_json_encode($processed), false);
        }
      }

    // ------------------------------------------------------------------
    // 每月任务：同月之内 >= 日期+时间比较 + JSON 数组去重
    // 若 1 号错过，4 号才有人访问时仍补执行 1 号的任务。
    // ------------------------------------------------------------------
    } elseif ($type === 'monthly') {
      $schedule_days = array_map('strval', (array) ($settings['schedule_days'] ?? []));
      $schedule_time = trim((string) ($settings['schedule_time'] ?? '10:00'));
      $current_datetime = current_time('Y-m-d H:i');

      $raw = get_option($last_slot_key, '[]');
      $processed = json_decode($raw, true);
      if (!is_array($processed)) {
        $processed = is_string($raw) && $raw !== '' ? [$raw] : [];
      }

      foreach ($schedule_days as $day) {
        $day = trim((string) $day);
        if ($day === '') {
          continue;
        }

        // 构造目标日期时间：YYYY-MM-DD HH:MM（与 current_datetime 格式一致，可直接字符串比较）
        $target_date = sprintf('%04d-%02d-%02d', (int) current_time('Y'), (int) current_time('n'), (int) $day);
        $target_datetime = $target_date . ' ' . $schedule_time;

        if ($current_datetime < $target_datetime) {
          continue; // 还没到时间
        }

        $candidate = 'monthly:' . $target_datetime;
        if (in_array($candidate, $processed, true)) {
          continue; // 这个时间点已执行过
        }

        $slot = $candidate;
        $processed[] = $slot;
        $processed = array_slice($processed, -30);
        update_option($last_slot_key, wp_json_encode($processed), false);
        break;
      }
    }

    if ($slot === false) {
      continue;
    }

    // 加锁 + 执行 + 解锁（所有类型共用）
    $lock_key = 'wp_ai_auto_lock_' . $safe_id;
    if (get_transient($lock_key)) {
      wp_ai_publish_log("[CRON] 任务 {$id} 自动流程仍在运行，跳过本次检查");
      continue;
    }

    set_transient($lock_key, 1, 30 * MINUTE_IN_SECONDS);

    try {
      wp_ai_publish_log("[CRON] 任务 {$id} ({$task['name']}) 触发自动生成流程，时间槽: {$slot}");
      wp_ai_publish_run_automatic_task($id, $task);
    } finally {
      delete_transient($lock_key);
    }
  }

  if (!$any_auto) {
    wp_ai_publish_log('[CRON] 没有找到自动模式的任务');
  }
}
