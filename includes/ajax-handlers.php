<?php

/**
 * ============================================================
 * 模块：AJAX 路由层 (AJAX Handlers)
 * 文件：includes/ajax-handlers.php
 * ============================================================
 *
 * 作用：
 * - 注册所有插件 AJAX Action（仅限已登录管理员）
 * - 统一做 nonce 校验（check_ajax_referer）
 * - 将业务逻辑委托给核心引擎或数据库模块
 * - 不包含任何业务逻辑（纯路由/胶水层）
 *
 * 注册的 AJAX Actions：
 * wp_ai_generate            → 批量生成标题/摘要
 * wp_ai_save_entry          → 保存/更新条目
 * wp_ai_delete_entry        → 删除条目
 * wp_ai_publish_entries     → 发布所有未发布条目
 * wp_ai_get_entries         → 读取所有条目列表
 * wp_ai_get_log             → 读取运行日志
 * wp_ai_get_generate_status → 读取生成任务进度
 * wp_ai_stop_generate       → 停止生成任务
 * wp_ai_get_publish_status  → 读取发布任务进度
 * wp_ai_stop_publish        → 停止发布任务
 *
 * 输入：
 * - HTTP POST $_POST（由前端 admin.js 通过 jQuery.ajax 发起）
 * - 必须包含 wp_ai nonce
 *
 * 输出：
 * - wp_send_json_success(mixed $data) 或 wp_send_json_error(mixed $data)
 *
 * 如何调用：
 * require_once plugin_dir_path(__FILE__) . 'includes/ajax-handlers.php';
 * // 此文件 require 后自动执行 add_action 注册，无需手动调用
 *
 * 依赖模块：
 * - includes/config.php               （wp_ai_merge_config_with_defaults, WP_AI_DEBUG）
 * - includes/task-status.php          （wp_ai_publish_log, wp_ai_get_task_status, wp_ai_set_task_status）
 * - includes/db-entries.php           （wp_ai_db_* 系列函数）
 * - includes/class-ai-publisher-core.php（WP_AI_Publisher_Core）
 * ============================================================
 */

if (!defined('ABSPATH')) {
  exit;
}

// ---------------------------------------------------------------------------
// 注册所有 AJAX Action（仅限已登录用户）
// ---------------------------------------------------------------------------

add_action('wp_ajax_wp_ai_generate',             'wp_ai_generate_callback');
add_action('wp_ajax_wp_ai_save_entry',           'wp_ai_save_entry_callback');
add_action('wp_ajax_wp_ai_delete_entry',         'wp_ai_delete_entry_callback');
add_action('wp_ajax_wp_ai_bulk_delete_entries',  'wp_ai_bulk_delete_entries_callback');
add_action('wp_ajax_wp_ai_publish_entries',      'wp_ai_publish_entries_callback');
add_action('wp_ajax_wp_ai_get_entries',          'wp_ai_get_entries_callback');
add_action('wp_ajax_wp_ai_get_log',              'wp_ai_get_log_callback');
add_action('wp_ajax_wp_ai_toggle_log',            'wp_ai_toggle_log_callback');
add_action('wp_ajax_wp_ai_clear_log',             'wp_ai_clear_log_callback');
add_action('wp_ajax_wp_ai_get_generate_status',  'wp_ai_get_generate_status_callback');
add_action('wp_ajax_wp_ai_stop_generate',         'wp_ai_stop_generate_callback');
add_action('wp_ajax_wp_ai_get_publish_status',   'wp_ai_get_publish_status_callback');
add_action('wp_ajax_wp_ai_stop_publish',          'wp_ai_stop_publish_callback');
add_action('wp_ajax_wp_ai_delete_prompt_template', 'wp_ai_delete_prompt_template_callback');
add_action('wp_ajax_wp_ai_delete_task', 'wp_ai_delete_task_callback');
add_action('wp_ajax_wp_ai_toggle_task_pause', 'wp_ai_toggle_task_pause_callback');

/**
 * 权限检查：要求管理员权限
 */
function wp_ai_require_manage_options_ajax(): void
{
  if (current_user_can('manage_options')) {
    return;
  }

  wp_send_json_error([
    'message' => __('权限不足。', 'wp-ai-publish'),
  ], 403);
}

// ---------------------------------------------------------------------------
// 指令模板 CRUD AJAX
// ---------------------------------------------------------------------------

/**
 * 删除一个 指令模板。
 *
 * @return void
 */
function wp_ai_delete_prompt_template_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();

  $template_id = isset($_POST['template_id']) ? sanitize_text_field(wp_unslash($_POST['template_id'])) : '';

  if (empty($template_id) || $template_id === 'default') {
    wp_send_json_error(['message' => __('不能删除默认模板。', 'wp-ai-publish')]);
    return;
  }

  $config = get_option('wp_ai_publish_config', []);
  if (!is_array($config)) $config = [];

  if (!isset($config['prompt_templates'][$template_id])) {
    wp_send_json_error(['message' => __('模板不存在。', 'wp-ai-publish')]);
    return;
  }

  unset($config['prompt_templates'][$template_id]);
  update_option('wp_ai_publish_config', $config);

  wp_send_json_success(['deleted' => $template_id]);
}

// ---------------------------------------------------------------------------
// 任务状态查询 & 停止
// ---------------------------------------------------------------------------

/**
 * 查询生成任务进度。
 *
 * @return void  wp_send_json_success(array status)
 */
function wp_ai_get_generate_status_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash($_POST['task_id'])) : 'default';
  wp_send_json_success(wp_ai_get_task_status('generate', $task_id));
}

/**
 * 停止生成任务（设置 stopped 标志，由 generate loop 轮询检测）。
 *
 * @return void
 */
function wp_ai_stop_generate_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash($_POST['task_id'])) : 'default';
  wp_ai_set_task_status('generate', [
    'stopped' => true,
    'running' => false,
    'message' => __('生成任务已被用户停止。', 'wp-ai-publish'),
  ], $task_id);
  wp_ai_publish_log("[DEBUG][ajax] 生成任务收到停止请求: {$task_id}");
  wp_send_json_success();
}

/**
 * 查询发布任务进度。
 *
 * @return void  wp_send_json_success(array status)
 */
function wp_ai_get_publish_status_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash($_POST['task_id'])) : 'default';
  wp_send_json_success(wp_ai_get_task_status('publish', $task_id));
}

/**
 * 停止发布任务（设置 stopped 标志）。
 *
 * @return void
 */
function wp_ai_stop_publish_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash($_POST['task_id'])) : 'default';
  wp_ai_set_task_status('publish', [
    'stopped' => true,
    'running' => false,
    'message' => __('发布任务已被用户停止。', 'wp-ai-publish'),
  ], $task_id);
  wp_ai_publish_log("[DEBUG][ajax] 发布任务收到停止请求: {$task_id}");
  wp_send_json_success();
}

/**
 * 读取运行日志数组。
 *
 * @return void  wp_send_json_success(string[] logs)
 */
function wp_ai_get_log_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();

  $logs = get_option('wp_ai_publish_log', []);

  // 使用与页面渲染相同的过滤函数
  $filters = isset($_POST['filters']) && is_array($_POST['filters'])
    ? $_POST['filters']
    : [];

  if (!empty($filters) && function_exists('wp_ai_publish_filter_logs')) {
    $logs = wp_ai_publish_filter_logs($logs, $filters);
  }

  $logs = array_reverse($logs);
  wp_send_json_success($logs);
}

/**
 * 清除运行日志。
 *
 * @return void  wp_send_json_success()
 */
function wp_ai_clear_log_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  update_option('wp_ai_publish_log', [], false);
  wp_send_json_success();
}

/**
 * 切换运行日志开关（AJAX）。
 */
function wp_ai_toggle_log_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  $config = get_option('wp_ai_publish_config', []);
  if (!is_array($config)) $config = [];
  if (!isset($config['basic']) || !is_array($config['basic'])) $config['basic'] = [];
  $config['basic']['enable_log'] = !empty($_POST['enabled']);
  update_option('wp_ai_publish_config', $config);
  wp_send_json_success();
}

// ---------------------------------------------------------------------------
// 条目 CRUD
// ---------------------------------------------------------------------------

/**
 * 读取条目列表（支持分页）。
 *
 * 如果传入了 page 和 per_page 参数，则返回 paginated 数据格式：
 * { entries: [], total: int, total_pages: int, page: int }
 * 否则返回 flat array 用于向后兼容。
 *
 * @return void
 */
function wp_ai_get_entries_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();

  if (isset($_POST['page'])) {
    $page = max(1, intval($_POST['page']));
    $per_page = isset($_POST['per_page']) ? max(1, intval($_POST['per_page'])) : 20;

    $args = [];
    if (isset($_POST['task_id'])) {
      $args['task_id'] = sanitize_text_field(wp_unslash($_POST['task_id']));
    }
    if (isset($_POST['filter_category'])) {
      $args['category_name'] = sanitize_text_field(wp_unslash($_POST['filter_category']));
    }
    if (isset($_POST['filter_status'])) {
      $args['status'] = sanitize_text_field(wp_unslash($_POST['filter_status']));
    }
    if (isset($_POST['orderby'])) {
      $args['orderby'] = sanitize_text_field(wp_unslash($_POST['orderby']));
    }
    if (isset($_POST['order'])) {
      $args['order'] = sanitize_text_field(wp_unslash($_POST['order']));
    }

    $entries = wp_ai_db_get_entries_paginated($page, $per_page, $args);
    $total = wp_ai_db_get_entries_count($args);
    $total_pages = $total > 0 ? ceil($total / $per_page) : 1;

    wp_send_json_success([
      'entries' => $entries,
      'total' => $total,
      'total_pages' => $total_pages,
      'page' => $page
    ]);
  } else {
    $args = [];
    if (isset($_POST['task_id'])) {
      $args['task_id'] = sanitize_text_field(wp_unslash($_POST['task_id']));
    }
    wp_send_json_success(wp_ai_db_get_entries_paginated(1, 9999, $args));
  }
}

/**
 * 保存（新建或更新）一个条目。
 *
 * PHP $_POST 字段：
 * entry[id]            int（0=新建）
 * entry[title]         string
 * entry[summary]       string
 * entry[category_name] string
 * entry[category_id]   int
 * entry[tags]          string（可选）
 *
 * @return void  wp_send_json_success(['id' => int])
 */
function wp_ai_save_entry_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  ob_start(); // 开启缓冲，防止中间有任何输出破坏 JSON

  $data = wp_unslash($_POST['entry'] ?? []);
  if (!is_array($data)) {
    ob_end_clean();
    wp_send_json_error(['message' => __('无效的 entry 参数。', 'wp-ai-publish')]);
    return;
  }

  // 确保携带当前活动任务 ID
  if (empty($data['task_id']) && isset($_POST['task_id'])) {
    $data['task_id'] = sanitize_text_field(wp_unslash($_POST['task_id']));
  }

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][ajax] 保存条目 id=' . ($data['id'] ?? 0));
  }

  $id = wp_ai_db_save_entry($data);
  if ($id > 0) {
    ob_end_clean();
    wp_send_json_success(['id' => $id]);
  } else {
    ob_end_clean();
    wp_send_json_error(['message' => __('数据库保存失败，请检查日志。', 'wp-ai-publish')]);
  }
}

/**
 * 删除指定 ID 的条目。
 *
 * PHP $_POST 字段：
 * id  int
 *
 * @return void
 */
function wp_ai_delete_entry_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  $id = intval($_POST['id'] ?? 0);

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][ajax] 删除条目 id=' . $id);
  }

  if (wp_ai_db_delete_entry($id)) {
    wp_send_json_success();
  } else {
    wp_send_json_error();
  }
}

/**
 * 批量删除条目。
 *
 * PHP $_POST 字段：
 * ids array
 *
 * @return void
 */
function wp_ai_bulk_delete_entries_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  $ids = $_POST['ids'] ?? [];

  if (!is_array($ids)) {
    wp_send_json_error(['message' => __('参数错误，缺少 ids。', 'wp-ai-publish')]);
    return;
  }

  $deleted = wp_ai_db_bulk_delete_entries($ids);
  wp_send_json_success(['deleted' => $deleted]);
}

// ---------------------------------------------------------------------------
// AI 生成
// ---------------------------------------------------------------------------

/**
 * 批量生成标题/摘要并写入数据库。
 *
 * PHP $_POST 字段：
 * generation_count  int（可选，备用字段 title_count）
 *
 * 流程：
 * * 1. 读取配置，校验 API Key
 * 2. 按分类权重分配生成数量
 * * 3. 批量调用 AI，解析 JSON，去重后写入数据库
 * * 4. 支持中途停止
 *
 * @return void  wp_send_json_success(['saved' => int, 'stopped' => bool])
 */
function wp_ai_generate_callback(): void
{
  @set_time_limit(0);
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();
  ob_start();
  $config = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  $template_id = isset($_POST['prompt_template_id'])
    ? sanitize_text_field(wp_unslash($_POST['prompt_template_id']))
    : 'default';

  if (empty($config['prompt_templates'][$template_id])) {
    $template_id = 'default';
  }

  $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash($_POST['task_id'])) : 'default';

  $count = isset($_POST['generation_count']) ? max(1, intval($_POST['generation_count'])) : 10;

  if (WP_AI_DEBUG) {
    wp_ai_publish_log("[DEBUG][ajax] 开始生成 task_id={$task_id} count={$count}");
  }

  $publisher  = new WP_AI_Publisher_Core($task_id);
  $task_config = $publisher->get_task_config(); // 需要在 Core 类中暴露此方法或直接使用

  if (empty($config['api']['api_key'])) {
    ob_end_clean();
    wp_send_json_error(['message' => __('请先在设置页填写 API Key。', 'wp-ai-publish')]);
    return;
  }

  $categories         = $task_config['categories'] ?? [];
  $ai_generated_titles = wp_ai_db_get_all_titles($task_id);
  $distribution       = $publisher->distribute_count_by_category($count);
  $batch_size         = max(1, intval($config['content']['batch_size'] ?? 5));
  $max_retry          = max(0, intval($config['content']['max_retry_count'] ?? 3));

  wp_ai_set_task_status('generate', [
    'running' => true,
    'stopped' => false,
    'total'   => $count,
    'done'    => 0,
    'message' => __('生成已开始。', 'wp-ai-publish'),
  ], $task_id);

  $saved_total     = 0;
  $processed_total = 0;

  foreach ($distribution as $cat_name => $target) {
    if ($target <= 0) {
      continue;
    }

    $status = wp_ai_get_task_status('generate', $task_id);
    if (!empty($status['stopped'])) {
      wp_ai_publish_log("[DEBUG][ajax] 生成任务已停止（分类循环）: {$task_id}");
      wp_ai_set_task_status('generate', [
        'running' => false,
        'message' => __('生成任务已被用户停止。', 'wp-ai-publish'),
      ], $task_id);
      ob_end_clean();
      wp_send_json_success(['saved' => $saved_total, 'stopped' => true]);
      return;
    }

    $cat_info = $categories[$cat_name] ?? [];
    $term     = get_term_by('name', $cat_name, 'category');
    $cat_id   = $term ? (int) $term->term_id : intval($cat_info['id'] ?? 0);
    $keywords = (array) ($cat_info['keywords'] ?? []);
    $topic    = implode(', ', $keywords);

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

    // 收集该分类下已有标题（去重）
    $existing_titles = $ai_generated_titles;
    if ($cat_id > 0) {
      $posts_in_cat = get_posts(['category' => $cat_id, 'numberposts' => -1]);
      foreach ($posts_in_cat as $p) {
        $existing_titles[] = is_object($p) ? $p->post_title : (string) $p;
      }
    }
    $existing_titles = array_unique(array_filter($existing_titles, 'is_scalar'));

    $generated      = 0;
    $retry          = 0;
    $excluded_titles = [];

    while ($generated < $target && $retry <= $max_retry) {
      $status = wp_ai_get_task_status('generate', $task_id);
      if (!empty($status['stopped'])) {
        wp_ai_publish_log("[DEBUG][ajax] 生成任务已停止（批次循环）: {$task_id}");
        wp_ai_set_task_status('generate', [
          'running' => false,
          'message' => __('生成任务已被用户停止。', 'wp-ai-publish'),
        ], $task_id);
        ob_end_clean();
        wp_send_json_success(['saved' => $saved_total, 'stopped' => true]);
        return;
      }

      $need          = $target - $generated;
      $current_batch = min($need, $batch_size);
      $prompt        = $publisher->build_prompt_batch($topic, $current_batch, $excluded_titles);

      if (WP_AI_DEBUG) {
        wp_ai_publish_log("[DEBUG][ajax] 分类 {$cat_name} 本批请求数={$current_batch}");
      }

      $gen_temperature = floatval($config['content']['title_temperature'] ?? 0.8);
      $gen_max_tokens  = intval($config['content']['title_max_tokens'] ?? 4000);
      $raw             = $publisher->call_api($prompt, $gen_temperature, $gen_max_tokens);

      if (!$raw) {
        wp_ai_publish_log("[ERROR][ajax] 分类 {$cat_name} API 调用失败");
        $retry++;
        continue;
      }

      $items = $publisher->extract_json_array($raw);
      if (empty($items)) {
        wp_ai_publish_log("[ERROR][ajax] 分类 {$cat_name} JSON 解析失败");
        $retry++;
        continue;
      }

      $saved_batch       = 0;
      $duplicates_in_batch = [];

      foreach ($items as $item) {
        if ($generated >= $target) {
          break;
        }

        $title = trim((string) ($item['title'] ?? ''));
        if (!$title) {
          continue;
        }

        if (in_array($title, $existing_titles, true)) {
          if (WP_AI_DEBUG) {
            wp_ai_publish_log("[DEBUG][ajax] 跳过重复标题: {$title}");
          }
          $duplicates_in_batch[] = $title;
          continue;
        }

        $existing_titles[]    = $title;
        $ai_generated_titles[] = $title;

        $summary   = trim((string) ($item['summary'] ?? ''));
        $tags_json = !empty($item['tags']) ? wp_json_encode($item['tags']) : '';

        // 写入数据库        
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
          'message' => __('生成进行中。', 'wp-ai-publish'),
        ], $task_id);
      }

      if ($saved_batch > 0) {
        $retry = 0;
        wp_ai_publish_log("[DEBUG][ajax] 分类 {$cat_name} 本批保存 {$saved_batch} 条");
      } elseif (!empty($duplicates_in_batch)) {
        $retry++;
        $excluded_titles = array_unique(array_merge($excluded_titles, $duplicates_in_batch));
      } else {
        $retry++;
      }

      sleep(1);
    }
  }

  wp_ai_publish_log("[DEBUG][ajax] 生成完成，总计 {$saved_total} 条");
  wp_ai_set_task_status('generate', [
    'running' => false,
    'stopped' => false,
    'total'   => $count,
    'done'    => min($count, max($processed_total, $saved_total)),
    'message' => __('生成完成。', 'wp-ai-publish'),
  ], $task_id);

  ob_end_clean();
  wp_send_json_success(['saved' => $saved_total, 'stopped' => false]);
}

// ---------------------------------------------------------------------------
// 发布
// ---------------------------------------------------------------------------

/**
 * 发布所有未发布条目（同步执行，可能耗时较长）。
 *
 * @return void  wp_send_json_success(['published' => int])
 */
function wp_ai_publish_entries_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();

  $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash($_POST['task_id'])) : 'default';

  if (WP_AI_DEBUG) {
    wp_ai_publish_log("[DEBUG][ajax] 开始发布 task_id={$task_id}");
  }

  @set_time_limit(0);
  $batch_size = 1;

  // 单次只发布 1 篇，避免单次请求过长导致超时。

  $entries = wp_ai_db_get_entries_paginated(1, 9999, [
    'task_id' => $task_id,
    'status'  => '0',
  ]);
  $publisher = new WP_AI_Publisher_Core($task_id);
  $result    = $publisher->publish_entries($entries, $batch_size);

  wp_send_json_success(['published' => $result['count'], 'is_done' => $result['is_done']]);
}

/**
 * 删除一个任务。
 * @return void
 */
function wp_ai_delete_task_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();

  $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash($_POST['task_id'])) : '';
  if (empty($task_id) || $task_id === 'default') {
    wp_send_json_error(['message' => __('不能删除默认任务。', 'wp-ai-publish')]);
    return;
  }

  $config = get_option('wp_ai_publish_config', []);
  if (!is_array($config)) {
    $config = [];
  }

  if (isset($config['tasks'][$task_id])) {
    unset($config['tasks'][$task_id]);
    update_option('wp_ai_publish_config', $config);
    wp_ai_delete_task_status('generate', $task_id);
    wp_ai_delete_task_status('publish', $task_id);
    delete_option('wp_ai_publish_task_last_time_' . sanitize_key($task_id));
    delete_option('wp_ai_publish_task_last_auto_slot_' . sanitize_key($task_id));
    delete_option('wp_ai_publish_task_img_ptr_' . sanitize_key($task_id));
    wp_ai_publish_log("[DEBUG][ajax] 任务已删除: {$task_id}");
    wp_send_json_success();
    return;
  }

  wp_send_json_error(['message' => __('任务不存在。', 'wp-ai-publish')]);
}

/**
 * 切换任务的暂停/恢复状态。
 *
 * @return void
 */
function wp_ai_toggle_task_pause_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  wp_ai_require_manage_options_ajax();

  $task_id = isset($_POST['task_id']) ? sanitize_text_field(wp_unslash($_POST['task_id'])) : '';
  if (empty($task_id)) {
    wp_send_json_error(['message' => __('缺少任务 ID。', 'wp-ai-publish')]);
    return;
  }

  $config = get_option('wp_ai_publish_config', []);
  if (!is_array($config)) {
    $config = [];
  }

  if (!isset($config['tasks'][$task_id])) {
    wp_send_json_error(['message' => __('任务不存在。', 'wp-ai-publish')]);
    return;
  }

  $current = !empty($config['tasks'][$task_id]['publish_settings']['paused']);
  $config['tasks'][$task_id]['publish_settings']['paused'] = !$current;

  // ===== 调试日志：记录所有任务关键词的原始状态 =====
  wp_ai_publish_log("[DEBUG][toggle] ===== 开始调试 =====");
  wp_ai_publish_log("[DEBUG][toggle] 操作任务: {$task_id}, 新状态: " . ($current ? '恢复' : '暂停'));
  wp_ai_publish_log("[DEBUG][toggle] 任务总数: " . count($config['tasks']));
  foreach ($config['tasks'] as $tid => $t) {
    $cats = $t['categories'] ?? [];
    if (is_array($cats)) {
      foreach ($cats as $cname => $ccfg) {
        $kw = $ccfg['keywords'] ?? 'NULL';
        $kw_type = gettype($kw);
        $kw_display = is_array($kw) ? '[' . implode(',', $kw) . ']' : (is_string($kw) ? $kw : $kw_type);
        wp_ai_publish_log("[DEBUG][toggle]   {$tid}/{$cname} keywords ({$kw_type}): {$kw_display}");
      }
    }
  }
  // ===== 调试日志结束 =====

  // 直接写回配置。统一的 pre_update_option 钩子会在写入时负责必要的规范化，
  // 避免在多个位置重复实现可能导致的数据转换错误。
  update_option('wp_ai_publish_config', $config);

  $new_state = $config['tasks'][$task_id]['publish_settings']['paused'] ? '已暂停' : '已恢复';
  wp_ai_publish_log("[DEBUG][ajax] 任务已{$new_state}: {$task_id}");

  wp_send_json_success(['paused' => $config['tasks'][$task_id]['publish_settings']['paused']]);
}
