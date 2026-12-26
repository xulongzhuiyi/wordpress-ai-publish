<?php

/**
 * ============================================================
 * 模块：GEO 改写 AJAX 路由层 (GEO AJAX Handlers)
 * 文件：includes/geo-ajax-handlers.php
 * ============================================================
 *
 * 作用：
 * - 注册 GEO 改写相关的 AJAX Action（仅限已登录管理员）
 * - 统一做 nonce 校验
 * - 将改写逻辑委托给 WP_AI_GEO_Rewrite 核心类
 *
 * 注册的 AJAX Actions：
 * wp_ai_geo_rewrite         → 执行 GEO 文章改写
 * wp_ai_geo_inspect         → 执行 GEO 文章质量检测评分
 * wp_ai_geo_get_templates   → 获取有 GEO 规则的模板列表
 *
 * 如何调用：
 *   require_once plugin_dir_path(__FILE__) . 'includes/geo-ajax-handlers.php';
 *   // 此文件 require 后自动执行 add_action，无需手动调用
 *
 * 依赖模块：
 *   - includes/config.php           （wp_ai_merge_config_with_defaults, WP_AI_DEBUG）
 *   - includes/task-status.php      （wp_ai_publish_log）
 *   - includes/class-geo-rewrite.php（WP_AI_GEO_Rewrite）
 * ============================================================
 */

if (!defined('ABSPATH')) {
  exit;
}

// ---------------------------------------------------------------------------
// 注册 AJAX Action
// ---------------------------------------------------------------------------

add_action('wp_ajax_wp_ai_geo_rewrite',       'wp_ai_geo_rewrite_callback');
add_action('wp_ajax_wp_ai_geo_inspect',        'wp_ai_geo_inspect_callback');
add_action('wp_ajax_wp_ai_geo_get_templates',   'wp_ai_geo_get_templates_callback');

/**
 * 执行 GEO 文章改写。
 *
 * 接收参数（POST）：
 *   - post_id            int      文章 ID（必填）
 *   - template_id        string   指令模板 ID
 *   - extra_requirements string   补充要求
 *   - language           string   目标语言
 */
function wp_ai_geo_rewrite_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  if (!current_user_can('manage_options')) {
    wp_send_json_error(['message' => __('权限不足。', 'wp-ai-publish')]);
    return;
  }

  $post_id            = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
  $template_id        = isset($_POST['template_id'])
    ? sanitize_text_field(wp_unslash($_POST['template_id']))
    : 'default';
  $extra_requirements = isset($_POST['extra_requirements'])
    ? sanitize_textarea_field(wp_unslash($_POST['extra_requirements']))
    : '';
  $language           = isset($_POST['language'])
    ? sanitize_text_field(wp_unslash($_POST['language']))
    : '';

  if ($post_id <= 0) {
    wp_send_json_error(['message' => __('无效的文章 ID。', 'wp-ai-publish')]);
    return;
  }

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][geo-ajax] GEO 改写请求：post_id=' . $post_id
      . ' template_id=' . $template_id
      . ' language=' . ($language ?: '站点默认')
      . ' extra_len=' . strlen($extra_requirements));
  }

  // 执行改写
  try {
    $geo   = new WP_AI_GEO_Rewrite();
    $result = $geo->rewrite_post($post_id, $template_id, $extra_requirements, $language);

    if ($result['success']) {
      wp_send_json_success([
        'content' => $result['content'],
        'title'   => $result['title'] ?? '',
        'tags'    => $result['tags'] ?? [],
      ]);
    } else {
      wp_send_json_error(['message' => $result['error']]);
    }
  } catch (Exception $e) {
    wp_ai_publish_log('[ERROR][geo-ajax] GEO 改写异常: ' . $e->getMessage());
    wp_send_json_error(['message' => __('GEO 改写失败，服务器异常。', 'wp-ai-publish')]);
  }
}

/**
 * 获取所有包含 GEO 改写规则的指令模板列表。
 *
 * 用于前端下拉选择器。只返回包含 geo_writing_rules 字段的模板。
 *
 * 返回：
 *   - data.templates: array<string, array{name: string, has_rules: bool}>
 */
function wp_ai_geo_get_templates_callback(): void
{
  // 权限 & nonce 校验
  check_ajax_referer('wp_ai_nonce');
  if (!current_user_can('manage_options')) {
    wp_send_json_error(['message' => __('权限不足。', 'wp-ai-publish')]);
    return;
  }

  $config    = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
  $templates = $config['prompt_templates'] ?? [];
  $list      = [];

  foreach ($templates as $id => $tpl) {
    $list[$id] = [
      'name'           => $tpl['name'] ?? $id,
      'has_rules'      => !empty($tpl['geo_writing_rules']),
      'has_inspection' => !empty($tpl['geo_inspection_rules']),
    ];
  }

  wp_send_json_success(['templates' => $list]);
}

/**
 * 执行 GEO 文章质量检测评分。
 *
 * 接收参数（POST）：
 *   - post_id            int      文章 ID（必填）
 *   - template_id        string   指令模板 ID（可选，默认 'default'）
 *
 * 返回：
 *   - data.scores: 评分结果 JSON（success 时）
 *   - data.error: 错误信息（失败时）
 */
function wp_ai_geo_inspect_callback(): void
{
  check_ajax_referer('wp_ai_nonce');
  if (!current_user_can('manage_options')) {
    wp_send_json_error(['message' => __('权限不足。', 'wp-ai-publish')]);
    return;
  }

  $post_id     = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
  $template_id = isset($_POST['template_id'])
    ? sanitize_text_field(wp_unslash($_POST['template_id']))
    : 'default';

  if ($post_id <= 0) {
    wp_send_json_error(['message' => __('无效的文章 ID。', 'wp-ai-publish')]);
    return;
  }

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][geo-ajax] 收到 GEO 检测请求：post_id=' . $post_id
      . ' template_id=' . $template_id);
  }

  try {
    $geo   = new WP_AI_GEO_Rewrite();
    $result = $geo->inspect_post($post_id, $template_id);

    if ($result['success']) {
      wp_send_json_success(['scores' => $result['scores']]);
    } else {
      wp_send_json_error(['message' => $result['error']]);
    }
  } catch (Exception $e) {
    wp_ai_publish_log('[ERROR][geo-ajax] GEO 检测异常: ' . $e->getMessage());
    wp_send_json_error(['message' => __('GEO 检测失败，服务器异常。', 'wp-ai-publish')]);
  }
}
