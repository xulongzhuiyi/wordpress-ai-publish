<?php

/**
 * Plugin Name:       WordPress AI Publish
 * Plugin URI:        https://www.xu-long.com/
 * Description:       使用 DeepSeek 等AI 生成文章标题、摘要、正文并自动发布的 AI 工具。
 * Version:           3.0.2
 * Author:            徐龙
 * Author URI:        https://www.xu-long.com/
 * License:           GPL v2 or later
 * Text Domain:       wp-ai-publish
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
// 模块加载（严格按依赖顺序）
// ---------------------------------------------------------------------------

$wp_ai_includes = plugin_dir_path(__FILE__) . 'includes/';

require_once $wp_ai_includes . 'config.php';               // [1] 配置管理 + WP_AI_DEBUG
require_once $wp_ai_includes . 'task-status.php';           // [2] 任务状态与日志
require_once $wp_ai_includes . 'db-entries.php';            // [3] 数据库 CRUD
require_once $wp_ai_includes . 'class-ai-publisher-core.php'; // [4] AI 核心引擎
require_once $wp_ai_includes . 'ajax-handlers.php';          // [5] AJAX 处理
require_once $wp_ai_includes . 'admin-menu.php';             // [6] 后台界面

// ---------------------------------------------------------------------------
// 激活 / 停用钩子
// ---------------------------------------------------------------------------

register_activation_hook(__FILE__, 'wp_ai_publish_activate');
register_deactivation_hook(__FILE__, 'wp_ai_publish_deactivate');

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
function wp_ai_publish_get_current_schedule_slot(array $settings, int $now): string|false
{
  $type = $settings['schedule_type'] ?? 'daily';
  $current_hour_min = date('H:i', $now);

  if ($type === 'daily') {
    $times = $settings['daily_post_times'] ?? [];
    foreach ((array) $times as $time) {
      if (trim((string) $time) === $current_hour_min) {
        return 'daily:' . date('Y-m-d H:i', $now);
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
    $current_day_name = strtolower(date('D', $now));
    return in_array($current_day_name, $days, true) ? 'weekly:' . date('Y-m-d H:i', $now) : false;
  }

  if ($type === 'monthly') {
    $days = array_map('strval', (array) ($settings['schedule_days'] ?? []));
    $current_day_num = date('j', $now);
    return in_array((string) $current_day_num, $days, true) ? 'monthly:' . date('Y-m-d H:i', $now) : false;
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
 */
function wp_ai_publish_cron_handler(): void
{
  $config = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  $tasks = $config['tasks'] ?? [];

  if (empty($tasks)) return;

  $now = current_time('timestamp');

  foreach ($tasks as $id => $task) {
    $settings = $task['publish_settings'] ?? [];
    if (($settings['execution_mode'] ?? 'manual') !== 'auto') {
      continue;
    }

    $slot = wp_ai_publish_get_current_schedule_slot($settings, $now);
    if ($slot === false) {
      continue;
    }

    $safe_id = sanitize_key($id);
    $last_slot_key = 'wp_ai_publish_task_last_auto_slot_' . $safe_id;
    if (get_option($last_slot_key) === $slot) {
      continue;
    }

    $lock_key = 'wp_ai_auto_lock_' . $safe_id;
    if (get_transient($lock_key)) {
      wp_ai_publish_log("[CRON] 任务 {$id} 自动流程仍在运行，跳过本次检查");
      continue;
    }

    update_option($last_slot_key, $slot, false);
    set_transient($lock_key, 1, 30 * MINUTE_IN_SECONDS);

    try {
      wp_ai_publish_log("[CRON] 任务 {$id} ({$task['name']}) 触发自动生成流程");
      wp_ai_publish_run_automatic_task($id, $task);
    } finally {
      delete_transient($lock_key);
    }
  }
}
