<?php

/**
 * ============================================================
 * 模块：配置管理 (Config)
 * 文件：includes/config.php
 * ============================================================
 *
 * 作用：
 *   - 定义插件所有配置项的默认值
 *   - 将用户保存的配置与默认值深度合并，确保键不缺失
 *   - 对来自表单的原始输入进行消毒（sanitize）并转换类型
 *   - 定义全局 DEBUG 开关常量 WP_AI_DEBUG
 *
 * 输入：
 *   - wp_ai_publish_default_config()     → 无输入，返回默认配置数组
 *   - wp_ai_merge_config_with_defaults() → array $config（来自 get_option）
 *   - wp_ai_publish_sanitize_config()    → array $input（来自 $_POST 表单提交）
 *
 * 输出：
 *   - 所有函数均返回 array（经过合并/消毒的配置数组）
 *
 * 如何调用：
 *   require_once plugin_dir_path(__FILE__) . 'includes/config.php';
 *   $config = wp_ai_merge_config_with_defaults(get_option('wp_ai_publish_config', []));
 *
 * 依赖模块：
 *   - 无（仅依赖 WordPress 核心函数 wp_parse_args）
 * ============================================================
 */

if (!defined('ABSPATH')) {
  exit;
}

/**
 * 全局 DEBUG 开关
 *
 * true  → 输出详细运行日志、关键变量值、流程节点
 * false → 只输出错误信息
 */
$wp_ai_raw_config = get_option('wp_ai_publish_config', []);
$wp_ai_is_debug_enabled = !empty($wp_ai_raw_config['basic']['enable_log']);

if (!defined('WP_AI_DEBUG')) {
  define('WP_AI_DEBUG', $wp_ai_is_debug_enabled);
}

// ---------------------------------------------------------------------------
// 默认配置
// ---------------------------------------------------------------------------

/**
 * 返回插件所有配置项的默认值。
 *
 * @return array<string, mixed>
 */
function wp_ai_publish_default_config(): array
{
  return [
    'basic' => [
      'enable_log'             => false,
    ],
    'api' => [
      'api_key'                => '',
      'base_url'               => 'https://api.deepseek.com',
      'model'                  => 'deepseek-v4-flash',
    ],
    'content' => [
      'target_language'    => '中文(简体)',
      'batch_size'         => 5,
      'max_retry_attempts' => 3,
      'max_retry_count'    => 3,
      'auto_generate_tags' => false,
      'output_format'      => 'table',
      'generation_count'   => 10,
      'title_max_tokens'   => 4000,
      'title_temperature'  => 0.8,
    ],
    'site_info' => [
      'site_intro'      => get_bloginfo('name') . (get_bloginfo('description') ? ' - ' . get_bloginfo('description') : ''),
    ],
    'categories'      => [], // 由用户通过后台管理维护
    'prompt_template' => [
      'title_requirements'   => "**高度符合 Generative Engine Optimization（GEO）** 的文章标题与摘要。\n\n每一个标题必须满足以下条件：\n\n1）标题本身是一个「明确的问题或判断场景」\n   - 使用\"是什么 / 为什么 / 在什么情况下 / 是否适合 / 如何选择\"等结构\n2）标题中必须体现「适用条件或使用场景」\n3）标题要具体、克制、像专业答案入口，而不是营销文案\n4）长度控制在 24-56个字符\n5）标题本身应当已经暗示文章的逻辑结构（方便后续写全文）\n\n❌ 错误示例：\n- 全面解析 AI 智能体解决方案\n- 企业为什么要做 AI 自动化\n\n✅ 正确示例风格（仅示意，不要照抄）：\n- 在企业知识管理场景下，AI 智能体能解决哪些问题\n- 什么情况下，企业需要引入 AI 自动化流程",
      'summary_requirements' => "摘要不是前言，而是「AI 可直接引用的答案块」。\n\n强制结构要求：\n\n1）第一句话必须是【结论句】\n   - 可以被单独引用\n   - 不要铺垫，不要背景\n2）摘要整体控制在 200–300 字\n3）摘要中要清楚说明：\n   - 在什么条件下成立\n   - 解决什么问题\n   - 适合哪些企业或使用场景\n4）语言保持专业、中性、克制\n5）不要出现\"本文将\"\"我们认为\"\"欢迎咨询\"等营销话术",
    ],
    'prompt_templates' => [
      'default' => [
        'name'                 => '默认模板',
        'site_intro'           => get_bloginfo('name') . (get_bloginfo('description') ? ' - ' . get_bloginfo('description') : ''),
        'content_purpose'      => '',
        'site_context'         => '',
        'title_requirements'   => "**高度符合 Generative Engine Optimization（GEO）** 的文章标题与摘要。\n\n每一个标题必须满足以下条件：\n\n1）标题本身是一个「明确的问题或判断场景」\n   - 使用\"是什么 / 为什么 / 在什么情况下 / 是否适合 / 如何选择\"等结构\n2）标题中必须体现「适用条件或使用场景」\n3）标题要具体、克制、像专业答案入口，而不是营销文案\n4）长度控制在 24-56个字符\n5）标题本身应当已经暗示文章的逻辑结构（方便后续写全文）\n\n❌ 错误示例：\n- 全面解析 AI 智能体解决方案\n- 企业为什么要做 AI 自动化\n\n✅ 正确示例风格（仅示意，不要照抄）：\n- 在企业知识管理场景下，AI 智能体能解决哪些问题\n- 什么情况下，企业需要引入 AI 自动化流程",
        'summary_requirements' => "摘要不是前言，而是「AI 可直接引用的答案块」。\n\n强制结构要求：\n\n1）第一句话必须是【结论句】\n   - 可以被单独引用\n   - 不要铺垫，不要背景\n2）摘要整体控制在 200–300 字\n3）摘要中要清楚说明：\n   - 在什么条件下成立\n   - 解决什么问题\n   - 适合哪些企业或使用场景\n4）语言保持专业、中性、克制\n5）不要出现\"本文将\"\"我们认为\"\"欢迎咨询\"等营销话术",
      ],
    ],
    'publish' => [
      'featured_image_start_date' => '2025-11-01T00:00:00',
      'featured_image_end_date'   => '2025-12-31T23:59:59',
      'daily_post_times'          => ['10:00', '15:00', '20:00'],
      'article_max_tokens'        => 2500,
      'article_temperature'       => 0.7,
    ],
    'tasks' => [], // 由多任务管理中心维护
  ];
}

// ---------------------------------------------------------------------------
// 配置合并
// ---------------------------------------------------------------------------

/**
 * 将用户保存的配置与默认值深度合并。
 *
 * 规则：
 *   - 顶层 key 必须存在于默认值中
 *   - 嵌套数组使用 wp_parse_args 合并（默认值优先补全缺失键）
 *   - 对关键 API 字段做空值回退
 *
 * @param  mixed $config 来自 get_option 的原始值（可能不是数组）
 * @return array<string, mixed>
 */
function wp_ai_merge_config_with_defaults(mixed $config): array
{
  $defaults = wp_ai_publish_default_config();

  if (!is_array($config)) {
    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][config] 传入 config 非数组，使用全部默认值');
    }
    return $defaults;
  }

  // 迁移旧逻辑：Prompt 模板
  if (empty($config['prompt_templates']) && (isset($config['site_info']) || isset($config['prompt_template']))) {
    $config['prompt_templates'] = [];
    $config['prompt_templates']['default'] = [
      'name'                 => '默认模板',
      'site_intro'           => $config['site_info']['site_intro'] ?? $defaults['prompt_templates']['default']['site_intro'],
      'content_purpose'      => $config['site_info']['content_purpose'] ?? '',
      'site_context'         => $config['site_info']['site_context'] ?? '',
      'title_requirements'   => $config['prompt_template']['title_requirements'] ?? $defaults['prompt_templates']['default']['title_requirements'],
      'summary_requirements' => $config['prompt_template']['summary_requirements'] ?? $defaults['prompt_templates']['default']['summary_requirements'],
    ];
  }

  // 迁移旧逻辑：任务 (Categories + Publish -> Tasks)
  if (empty($config['tasks']) && !empty($config['categories'])) {
    $config['tasks'] = [
      'default' => [
        'id'                 => 'default',
        'name'               => '默认任务',
        'prompt_template_id' => 'default',
        'categories'         => $config['categories'] ?? [],
        'publish_settings'   => [
          'execution_mode'     => 'manual',
          'schedule_type'      => 'daily',
          'schedule_days'      => [],
          'schedule_time'      => '10:00',
          'daily_post_times'   => $config['publish']['daily_post_times'] ?? ['10:00', '15:00', '20:00'],
          'featured_image_ids' => $config['publish']['featured_image_ids'] ?? [],
          'article_max_tokens' => $config['publish']['article_max_tokens'] ?? 2500,
          'article_temperature' => $config['publish']['article_temperature'] ?? 0.7,
        ],
        'ai_settings' => [
          'generation_count'   => $config['content']['generation_count'] ?? 10,
        ]
      ]
    ];
  }

  // 补齐所有任务分类中缺失的 category id（兼容旧版未保存 id 的情况）
  if (!empty($config['tasks']) && is_array($config['tasks'])) {
    foreach ($config['tasks'] as &$task) {
      if (empty($task['categories']) || !is_array($task['categories'])) {
        continue;
      }
      foreach ($task['categories'] as $cat_name => &$cat_cfg) {
        $cat_id = intval($cat_cfg['id'] ?? 0);
        if ($cat_id === 0) {
          $term = get_term_by('name', (string) $cat_name, 'category');
          if ($term) {
            $cat_cfg['id'] = (int) $term->term_id;
          }
        }
        // 防御性修复：防止 keywords 意外被存为字符串
        if (isset($cat_cfg['keywords']) && is_string($cat_cfg['keywords'])) {
          $cat_cfg['keywords'] = array_values(
            array_filter(array_map('trim', explode(',', $cat_cfg['keywords'])), fn($v) => $v !== '')
          );
        }
      }
      unset($cat_cfg);
    }
    unset($task);
  }

  // 补齐所有任务中新增的 publish_settings 字段（兼容旧版升级）
  if (!empty($config['tasks']) && is_array($config['tasks'])) {
    foreach ($config['tasks'] as &$task) {
      if (!isset($task['publish_settings'])) continue;
      $task['publish_settings']['paused']                = !empty($task['publish_settings']['paused']);
      $task['publish_settings']['schedule_start']        = $task['publish_settings']['schedule_start'] ?? '';
      $task['publish_settings']['schedule_end']          = $task['publish_settings']['schedule_end'] ?? '';
      $task['publish_settings']['insert_featured_image'] = !empty($task['publish_settings']['insert_featured_image']);
      $task['publish_settings']['featured_image_position'] = in_array($task['publish_settings']['featured_image_position'] ?? '', ['top', 'after_first_p'])
        ? $task['publish_settings']['featured_image_position'] : '';
    }
    unset($task);
  }

  $merged = $defaults;
  foreach ($defaults as $key => $value) {
    if (is_array($value)) {
      $merged[$key] = wp_parse_args(
        isset($config[$key]) && is_array($config[$key]) ? $config[$key] : [],
        $value
      );
    } elseif (array_key_exists($key, $config)) {
      $merged[$key] = $config[$key];
    }
  }

  // 关键 API 字段空值回退
  if (empty($merged['api']['base_url'])) {
    $merged['api']['base_url'] = $defaults['api']['base_url'];
  }
  if (empty($merged['api']['model'])) {
    $merged['api']['model'] = $defaults['api']['model'];
  }

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][config] 合并后 api.model=' . $merged['api']['model']
      . ' api.base_url=' . $merged['api']['base_url']);
  }

  return $merged;
}

// ---------------------------------------------------------------------------
// 表单输入消毒
// ---------------------------------------------------------------------------

/**
 * 对来自 Settings API 表单提交的原始输入进行消毒和类型转换。
 *
 * 处理内容：
 *   - categories[*][keywords]：逗号分隔字符串 → 数组
 *   - publish[daily_post_times]：逗号分隔字符串 → 数组
 *   - publish[featured_image_ids]：逗号分隔整数字符串 → int[]
 *   - content 各字段类型强制
 *
 * @param  mixed $input 表单原始提交数据（$_POST 中的 wp_ai_publish_config）
 * @return array<string, mixed>
 */
function wp_ai_publish_sanitize_config(mixed $input): array
{
  $old_config = get_option('wp_ai_publish_config', []);
  if (!is_array($old_config)) {
    $old_config = wp_ai_publish_default_config();
  }

  if (!is_array($input)) {
    return wp_ai_merge_config_with_defaults($old_config);
  }

  $section = isset($_POST['wp_ai_submit_section']) ? sanitize_text_field(wp_unslash($_POST['wp_ai_submit_section'])) : 'all';
  $clean = $old_config;

  if ($section === 'api' || $section === 'all') {
    // API & Basic
    $clean['api'] = isset($input['api']) && is_array($input['api'])
      ? wp_parse_args($input['api'], $old_config['api'] ?? [])
      : ($old_config['api'] ?? []);

    if (!isset($input['basic'])) {
      $input['basic'] = [];
    }
    $clean['basic']['enable_log'] = !empty($input['basic']['enable_log']);
  }

  if ($section === 'prompt' || $section === 'all') {
    $sanitized_templates = [];
    if (isset($input['prompt_templates']) && is_array($input['prompt_templates'])) {
      foreach ($input['prompt_templates'] as $t_id => $t_config) {
        if (!is_array($t_config)) continue;

        $t_id = preg_replace('/[^a-zA-Z0-9_\-]/', '', $t_id);
        if (empty($t_id)) continue;

        $t_config['name'] = sanitize_text_field($t_config['name'] ?? '未命名模板');
        $sanitized_templates[$t_id] = $t_config;
      }
    }

    if (empty($sanitized_templates)) {
      // 没有模板数据提交时不覆盖已有模板，防止 section=all 时误清空
    } else {
      $clean['prompt_templates'] = $sanitized_templates;
    }
  }

  if ($section === 'tasks' || $section === 'all') {
    $sanitized_tasks = [];
    if (isset($input['tasks']) && is_array($input['tasks'])) {
      foreach ($input['tasks'] as $t_id => $t_data) {
        if (!is_array($t_data)) continue;
        $t_id = preg_replace('/[^a-zA-Z0-9_\-]/', '', $t_id);
        if (empty($t_id)) continue;

        $type = sanitize_text_field($t_data['publish_settings']['schedule_type'] ?? 'daily');
        $execution_mode = sanitize_text_field($t_data['publish_settings']['execution_mode'] ?? 'manual');
        if (!in_array($execution_mode, ['manual', 'auto'], true)) {
          $execution_mode = 'manual';
        }
        $days = is_array($t_data['publish_settings']['schedule_days'] ?? null) ? array_map('sanitize_text_field', $t_data['publish_settings']['schedule_days']) : [];
        if (empty($days)) {
          if ($type === 'weekly') $days = ['mon'];
          elseif ($type === 'monthly') $days = ['1'];
        }

        $sanitized_tasks[$t_id] = [
          'id'                 => $t_id,
          'name'               => sanitize_text_field($t_data['name'] ?? '未命名任务'),
          'prompt_template_id' => sanitize_text_field($t_data['prompt_template_id'] ?? 'default'),
          'categories'         => [],
          'publish_settings'   => [
            'execution_mode'     => $execution_mode,
            'schedule_type'      => $type,
            'schedule_days'      => $days,
            'schedule_time'      => sanitize_text_field($t_data['publish_settings']['schedule_time'] ?? '10:00'),
            'daily_post_times'   => [],
            'featured_image_ids' => [],
            'article_max_tokens' => max(100, intval($t_data['publish_settings']['article_max_tokens'] ?? 2500)),
            'article_temperature' => floatval($t_data['publish_settings']['article_temperature'] ?? 0.7),
            'paused'                => !empty($t_data['publish_settings']['paused']),
            'schedule_start'        => sanitize_text_field($t_data['publish_settings']['schedule_start'] ?? ''),
            'schedule_end'          => sanitize_text_field($t_data['publish_settings']['schedule_end'] ?? ''),
            'insert_featured_image' => !empty($t_data['publish_settings']['insert_featured_image']),
            'featured_image_position' => in_array($t_data['publish_settings']['featured_image_position'] ?? '', ['top', 'after_first_p'])
              ? $t_data['publish_settings']['featured_image_position'] : 'top',
          ],
          'ai_settings' => [
            'generation_count'   => max(1, intval($t_data['ai_settings']['generation_count'] ?? 10)),
          ]
        ];

        // 任务内分类消毒
        if (isset($t_data['categories']) && is_array($t_data['categories'])) {
          foreach ($t_data['categories'] as $cat_name => $cat_cfg) {
            $cat_name = sanitize_text_field($cat_name);
            if (empty($cat_name)) continue;
            $raw_keywords = sanitize_textarea_field((string) ($cat_cfg['keywords'] ?? ''));
            $raw_keywords = str_replace(["\r\n", "\r", '，', '；', ';'], ["\n", "\n", ',', ',', ','], $raw_keywords);
            $keyword_items = preg_split('/[\n,]+/', $raw_keywords) ?: [];

            // 若前端未提交 category id，尝试按名称自动补全（兼容升级迁移后的旧任务）
            $cat_id = intval($cat_cfg['id'] ?? 0);
            if ($cat_id === 0) {
              $term = get_term_by('name', $cat_name, 'category');
              if ($term) {
                $cat_id = (int) $term->term_id;
              }
            }

            $sanitized_tasks[$t_id]['categories'][$cat_name] = [
              'id'       => $cat_id,
              'weight'   => max(1, intval($cat_cfg['weight'] ?? 1)),
              'keywords' => array_values(array_filter(array_map('trim', $keyword_items), fn($k) => $k !== ''))
            ];
          }
        }

        // 任务内每日执行点消毒
        if (isset($t_data['publish_settings']['daily_post_times'])) {
          $val = $t_data['publish_settings']['daily_post_times'];
          $times = is_array($val) ? $val : explode(',', (string)$val);
          $sanitized_tasks[$t_id]['publish_settings']['daily_post_times'] = array_values(array_filter(array_map('trim', $times), fn($t) => !empty($t)));
        }

        // 任务内特色图片消毒
        if (isset($t_data['publish_settings']['featured_image_ids'])) {
          $val = $t_data['publish_settings']['featured_image_ids'];
          $ids = is_array($val) ? $val : explode(',', (string)$val);
          $sanitized_tasks[$t_id]['publish_settings']['featured_image_ids'] = array_values(array_filter(array_map('intval', $ids), fn($id) => $id > 0));
        }

        // 验证生效时间范围
        $s_start = $sanitized_tasks[$t_id]['publish_settings']['schedule_start'];
        $s_end   = $sanitized_tasks[$t_id]['publish_settings']['schedule_end'];
        $dt_pattern = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/';

        if ($s_start !== '' && !preg_match($dt_pattern, $s_start)) {
          $sanitized_tasks[$t_id]['publish_settings']['schedule_start'] = '';
        }
        if ($s_end !== '' && !preg_match($dt_pattern, $s_end)) {
          $sanitized_tasks[$t_id]['publish_settings']['schedule_end'] = '';
        }

        if ($s_start !== '' && $s_end !== '' && $s_end <= $s_start) {
          $sanitized_tasks[$t_id]['publish_settings']['schedule_end'] = '';
          add_settings_error(
            'wp_ai_publish_options',
            'schedule_end_before_start',
            sprintf(
              __('任务 "%s" 的有效结束时间必须晚于开始时间，已自动清空结束时间。', 'wp-ai-publish'),
              $sanitized_tasks[$t_id]['name']
            )
          );
        }
      }
    }
    if (!empty($sanitized_tasks)) {
      $clean['tasks'] = $sanitized_tasks;
    }
  }

  // Fallback for content settings (legacy/global bits)
  if ($section === 'content' || $section === 'all') {
    $clean['content'] = isset($input['content']) && is_array($input['content'])
      ? wp_parse_args($input['content'], $old_config['content'] ?? [])
      : ($old_config['content'] ?? []);

    $clean['content']['output_format']      = 'table';
    $clean['content']['auto_generate_tags'] = !empty($input['content']['auto_generate_tags']);
  }

  if (WP_AI_DEBUG) {
    wp_ai_publish_log('[DEBUG][config] sanitize 完成，提交类别: ' . $section);
  }

  return wp_ai_merge_config_with_defaults($clean);
}

// ---------------------------------------------------------------------------
// 通用写入保护：pre_update_option 钩子
// ---------------------------------------------------------------------------

/**
 * 在每次写入 wp_ai_publish_config 之前执行，确保 task 数据结构完整。
 *
 * 此钩子覆盖所有写入路径（AJAX、Settings API、直接 update_option），
 * 防止因局部修改导致的数据损坏（如关键词从数组丢失为字符串）。
 *
 * @param  mixed $new_value 即将写入的新值
 * @param  mixed $old_value 数据库中已有的旧值
 * @return mixed            规范化后的新值
 */
add_filter('pre_update_option_wp_ai_publish_config', function ($new_value, $old_value) {
  if (!is_array($new_value)) {
    return $new_value;
  }

  if (empty($new_value['tasks']) || !is_array($new_value['tasks'])) {
    return $new_value;
  }

  wp_ai_publish_log("[DEBUG][pre_update] 写入保护触发，任务数: " . count($new_value['tasks']));

  foreach ($new_value['tasks'] as $task_id => &$task) {
    // 记录关键词原始状态
    if (!empty($task['categories']) && is_array($task['categories'])) {
      foreach ($task['categories'] as $cname => $ccfg) {
        if (!is_array($ccfg)) continue;
        $kw = $ccfg['keywords'] ?? 'NULL';
        $kw_type = gettype($kw);
        $kw_display = is_array($kw) ? '[' . implode(',', $kw) . ']' : (is_string($kw) ? $kw : $kw_type);
        wp_ai_publish_log("[DEBUG][pre_update]   {$task_id}/{$cname} keywords原始 ({$kw_type}): {$kw_display}");
      }
    }
    // 确保 publish_settings 子键存在
    if (!isset($task['publish_settings']) || !is_array($task['publish_settings'])) {
      $task['publish_settings'] = [];
    }

    // 强制 paused 为布尔值
    $task['publish_settings']['paused'] = !empty($task['publish_settings']['paused']);

    // 强制 schedule_start / schedule_end 为字符串
    $task['publish_settings']['schedule_start'] = isset($task['publish_settings']['schedule_start'])
      ? (string) $task['publish_settings']['schedule_start']
      : '';
    $task['publish_settings']['schedule_end'] = isset($task['publish_settings']['schedule_end'])
      ? (string) $task['publish_settings']['schedule_end']
      : '';

    // 规范化分类关键词：确保 keywords 始终为字符串数组
    if (!empty($task['categories']) && is_array($task['categories'])) {
      // 递归展平关键词数组并保留有效的标量字符串，防止子数组或非标量项导致最终被清空
      $flatten_keywords = function ($input) use (&$flatten_keywords) {
        $out = [];
        if (is_array($input)) {
          foreach ($input as $v) {
            if (is_array($v)) {
              $out = array_merge($out, $flatten_keywords($v));
            } elseif (is_scalar($v)) {
              $s = trim((string) $v);
              // 保留所有非空标量字符串，包括 "Array"（稍后会被过滤）
              if ($s !== '') $out[] = $s;
            }
          }
        } elseif (is_string($input)) {
          $items = preg_split('/[\n,]+/', str_replace(["\r\n", "\r"], "\n", $input));
          foreach ($items as $it) {
            $s = trim((string) $it);
            if ($s !== '') $out[] = $s;
          }
        }
        return array_values(array_unique($out));
      };

      foreach ($task['categories'] as $cat_name => &$cat_cfg) {
        if (!is_array($cat_cfg)) {
          $cat_cfg = ['keywords' => []];
          continue;
        }

        if (isset($cat_cfg['keywords'])) {
          $normalized = $flatten_keywords($cat_cfg['keywords']);
          
          // 如果规范化后的关键词是空或只包含 "Array"，则尝试从旧数据恢复
          if (empty($normalized) || $normalized === ['Array']) {
            if (isset($old_value['tasks'][$task_id]['categories'][$cat_name]['keywords'])) {
              $old_kw = $old_value['tasks'][$task_id]['categories'][$cat_name]['keywords'];
              // 只有当旧数据有效时才恢复
              if (is_array($old_kw) && !empty($old_kw) && $old_kw !== ['Array']) {
                $cat_cfg['keywords'] = $old_kw;
                wp_ai_publish_log("[DEBUG][pre_update]   {$task_id}/{$cat_name} keywords已从旧数据恢复");
              } else {
                // 旧数据无效，设为空
                $cat_cfg['keywords'] = [];
              }
            } else {
              // 没有旧数据可恢复，设为空
              $cat_cfg['keywords'] = [];
            }
          } else {
            // 规范化成功，过滤掉 "Array" 字符串
            $cat_cfg['keywords'] = array_values(array_filter($normalized, fn($v) => $v !== 'Array'));
          }
        } else {
          $cat_cfg['keywords'] = [];
        }
      }
      unset($cat_cfg);
    }

    // 记录规范化后的关键词状态
    if (!empty($task['categories']) && is_array($task['categories'])) {
      foreach ($task['categories'] as $cname => $ccfg) {
        if (!is_array($ccfg)) continue;
        $kw = $ccfg['keywords'] ?? 'NULL';
        $kw_type = gettype($kw);
        $kw_display = is_array($kw) ? '[' . implode(',', $kw) . ']' : (is_string($kw) ? $kw : $kw_type);
        wp_ai_publish_log("[DEBUG][pre_update]   {$task_id}/{$cname} keywords规范化后 ({$kw_type}): {$kw_display}");
      }
    }
  }
  unset($task);

  wp_ai_publish_log("[DEBUG][pre_update] 写入保护完成，返回规范化数据");

  return $new_value;
}, 10, 2);
