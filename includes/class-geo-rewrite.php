<?php

/**
 * ============================================================
 * 模块：GEO 文章改写引擎 (GEO Rewrite Engine)
 * 文件：includes/class-geo-rewrite.php
 * ============================================================
 *
 * 作用：
 *   - 封装 GEO（Generative Engine Optimization）文章改写能力
 *   - 读取 Gutenberg 草稿 → 构建 GEO 优化 Prompt → 调用 AI → 返回改写后 HTML
 *   - 从文章内容提取图片、SEO 关键词、企业信息等上下文
 *   - 与现有 WP_AI_Publisher_Core 共享 API 调用层
 *
 * 使用方式：
 *   $geo = new WP_AI_GEO_Rewrite();
 *   $result = $geo->rewrite_post($post_id, 'default', $extra_requirements);
 *   // $result = ['content' => '...', 'images' => [...], 'keywords' => '...']
 *
 * 依赖模块：
 *   - includes/config.php    （wp_ai_merge_config_with_defaults, WP_AI_DEBUG, WP_AI_GEO_DEFAULT_RULES）
 *   - includes/task-status.php（wp_ai_publish_log）
 *   - includes/class-ai-publisher-core.php（WP_AI_Publisher_Core::call_api）
 * ============================================================
 */

if (!defined('ABSPATH')) {
  exit;
}

class WP_AI_GEO_Rewrite
{
  /** @var array<string, mixed> 合并后的完整配置 */
  private array $config;

  /** @var WP_AI_Publisher_Core|null AI 核心引擎实例 */
  private ?WP_AI_Publisher_Core $core = null;

  /**
   * 构造函数
   *
   * @param string $task_id 可选的任务 ID（用于读取任务级别的 GEO 配置）
   */
  public function __construct(string $task_id = 'default')
  {
    $this->config = wp_ai_merge_config_with_defaults(
      get_option('wp_ai_publish_config', [])
    );

    // 复用现有 AI 核心引擎的 API 调用能力
    if (class_exists('WP_AI_Publisher_Core')) {
      $this->core = new WP_AI_Publisher_Core($task_id);
    }

    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][geo] GEO 改写引擎初始化完成');
    }
  }

  /**
   * ============================================================
   * 主入口：执行 GEO 改写
   * ============================================================
   *
   * @param  int    $post_id           文章 ID
   * @param  string $template_id       使用的指令模板 ID
   * @param  string $extra_requirements 用户额外补充要求（可选）
   * @param  string $language           目标语言（如 "中文(简体)"、"English (US)"）
   * @return array{success: bool, content?: string, title?: string, tags?: int[], error?: string}
   */
  public function rewrite_post(
    int $post_id,
    string $template_id = 'default',
    string $extra_requirements = '',
    string $language = ''
  ): array {
    // 1. 获取文章数据
    $post = get_post($post_id);
    if (!$post) {
      return ['success' => false, 'error' => __('文章不存在。', 'wp-ai-publish')];
    }

    $title   = $post->post_title;
    $content = $post->post_content;

    if (empty(trim($content))) {
      return ['success' => false, 'error' => __('文章内容为空，请先写草稿。', 'wp-ai-publish')];
    }

    // 确定语言：优先使用传入值，否则取站点默认语言
    if (empty($language)) {
      $language = $this->config['content']['target_language'] ?? wp_ai_publish_get_site_language();
    }

    // 2. 检查 API Key
    if (empty($this->config['api']['api_key'])) {
      return ['success' => false, 'error' => __('API Key 未配置，请在 AI 发布 → API 配置 中填写。', 'wp-ai-publish')];
    }

    // 3. 构建完整 Prompt
    $prompt = $this->build_geo_prompt($post_id, $template_id, $extra_requirements, $language);

    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][geo] Prompt 长度=' . strlen($prompt) . ' 字符');
    }

    // 4. 调用 AI API
    $result = $this->call_api($prompt);

    if (!$result) {
      return ['success' => false, 'error' => __('AI API 调用失败，请查看运行日志。', 'wp-ai-publish')];
    }

    // 5. 解析 AI 返回的 JSON
    $parsed = $this->parse_rewrite_json($result);

    if (!$parsed) {
      // JSON 解析失败时降级：将返回文本作为纯 HTML
      $clean_html = $this->normalize_result_html($result);
      if (empty($clean_html)) {
        return ['success' => false, 'error' => __('AI 返回内容解析失败，请重试。', 'wp-ai-publish')];
      }
      return [
        'success' => true,
        'content' => $clean_html,
        'title'   => $post->post_title,
        'tags'    => [],
      ];
    }

    // 净化正文 HTML
    $clean_html = $this->normalize_result_html($parsed['content_html'] ?? '');
    if (empty($clean_html)) {
      return ['success' => false, 'error' => __('AI 返回内容为空，请重试。', 'wp-ai-publish')];
    }

    // 获取/创建标签 ID
    $tag_ids = $this->resolve_tag_ids($parsed['tags'] ?? []);

    // 最终标题
    $new_title = !empty($parsed['title']) ? $parsed['title'] : $post->post_title;

    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][geo] GEO 改写成功：标题="' . $new_title . '"，标签=' . count($tag_ids) . '个，正文=' . strlen($clean_html) . '字符');
    }

    return [
      'success' => true,
      'content' => $clean_html,
      'title'   => $new_title,
      'tags'    => $tag_ids,
    ];
  }

  /**
   * 解析 AI 返回的 JSON（含 title / tags / content_html）。
   *
   * @param  string $text AI 返回原始文本
   * @return array|null 解析成功返回数组
   */
  private function parse_rewrite_json(string $text): ?array
  {
    $text = preg_replace('/^```(?:json)?\s*/i', '', $text);
    $text = preg_replace('/\s*```$/', '', $text);

    $data = json_decode($text, true);
    if (is_array($data) && isset($data['content_html'])) {
      return [
        'title'       => isset($data['title']) ? trim((string) $data['title']) : '',
        'tags'        => isset($data['tags']) && is_array($data['tags']) ? $data['tags'] : [],
        'content_html' => (string) $data['content_html'],
      ];
    }

    // 容错：提取 JSON 对象
    if (preg_match('/\{[\s\S]*"content_html"[\s\S]*\}/', $text, $m)) {
      $data = json_decode($m[0], true);
      if (is_array($data) && isset($data['content_html'])) {
        return [
          'title'       => isset($data['title']) ? trim((string) $data['title']) : '',
          'tags'        => isset($data['tags']) && is_array($data['tags']) ? $data['tags'] : [],
          'content_html' => (string) $data['content_html'],
        ];
      }
    }

    return null;
  }

  /**
   * 将标签名称数组解析为 WordPress term_id 数组。
   * 不存在的标签自动创建。
   *
   * @param  array $tag_names 标签名称数组
   * @return int[]
   */
  private function resolve_tag_ids(array $tag_names): array
  {
    $ids = [];
    foreach ($tag_names as $name) {
      $name = trim((string) $name);
      if ($name === '') {
        continue;
      }
      $term = term_exists($name, 'post_tag');
      if ($term) {
        $ids[] = (int) (is_array($term) ? $term['term_id'] : $term);
        continue;
      }
      $result = wp_insert_term($name, 'post_tag');
      if (!is_wp_error($result)) {
        $ids[] = (int) $result['term_id'];
      }
    }
    return $ids;
  }

  /**
   * ============================================================
   * GEO 文章质量检测
   * ============================================================
   *
   * 对指定文章进行各维度打分，返回评分结果和改进建议。
   *
   * @param  int    $post_id     文章 ID
   * @param  string $template_id 使用的指令模板 ID（用于读取检测规则）
   * @return array{success: bool, scores?: array, error?: string}
   */
  public function inspect_post(
    int $post_id,
    string $template_id = 'default'
  ): array {
    $post = get_post($post_id);
    if (!$post) {
      return ['success' => false, 'error' => __('文章不存在。', 'wp-ai-publish')];
    }

    $title   = $post->post_title;
    $content = $post->post_content;

    if (empty(trim($content))) {
      return ['success' => false, 'error' => __('文章内容为空，无法检测。', 'wp-ai-publish')];
    }

    if (empty($this->config['api']['api_key'])) {
      return ['success' => false, 'error' => __('API Key 未配置。', 'wp-ai-publish')];
    }

    // 构建检测 Prompt
    $prompt = $this->build_inspect_prompt($post_id, $template_id);

    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][geo] 检测 Prompt 长度=' . strlen($prompt) . ' 字符');
    }

    // 调用 API
    $result = $this->call_api($prompt);

    if (!$result) {
      return ['success' => false, 'error' => __('AI 检测调用失败，请查看运行日志。', 'wp-ai-publish')];
    }

    // 解析 JSON 结果
    $scores = $this->extract_inspect_json($result);

    if (!$scores) {
      return ['success' => false, 'error' => __('检测结果解析失败，请重试。', 'wp-ai-publish')];
    }

    return [
      'success' => true,
      'scores'  => $scores,
    ];
  }

  /**
   * 构建文章质量检测的 Prompt。
   *
   * @param  int    $post_id     文章 ID
   * @param  string $template_id 指令模板 ID
   * @return string
   */
  public function build_inspect_prompt(
    int $post_id,
    string $template_id = 'default'
  ): string {
    $post    = get_post($post_id);
    $title   = $post ? $post->post_title : '';
    $content = $post ? $post->post_content : '';

    // 读取检测规则（模板 > 默认常量）
    $templates = $this->config['prompt_templates'] ?? [];
    $template  = $templates[$template_id] ?? ($templates['default'] ?? []);
    $rules     = $template['geo_inspection_rules'] ?? WP_AI_GEO_DEFAULT_INSPECTION_RULES;

    // 企业信息（用于辅助判断企业信息植入维度）
    $company_info = $this->get_company_info($template_id);

    $prompt  = "# GEO 文章质量检测任务\n\n";
    $prompt .= "请对以下文章进行全面的 GEO 质量评估。\n\n";
    $prompt .= "文章标题：{$title}\n\n";
    $prompt .= "---\n\n";
    $prompt .= "## 文章全文\n\n";
    $prompt .= $content . "\n\n";
    $prompt .= "---\n\n";

    if (!empty($company_info)) {
      $prompt .= "## 企业信息（参考）\n\n";
      $prompt .= $company_info . "\n\n";
      $prompt .= "---\n\n";
    }

    // 注入检测规则
    $prompt .= $rules;

    return $prompt;
  }

  /**
   * ============================================================
   * 构建完整的 GEO 改写 Prompt
   * ============================================================
   *
   * @param  int    $post_id           文章 ID
   * @param  string $template_id       指令模板 ID
   * @param  string $extra_requirements 用户额外补充要求（可选）
   * @return string 完整的 Prompt 文本
   */
  public function build_geo_prompt(
    int $post_id,
    string $template_id = 'default',
    string $extra_requirements = '',
    string $language = ''
  ): string {
    $post   = get_post($post_id);
    $title  = $post ? $post->post_title : '';
    $content = $post ? $post->post_content : '';

    if (empty($language)) {
      $language = $this->config['content']['target_language'] ?? wp_ai_publish_get_site_language();
    }

    // 读取指令模板
    $templates = $this->config['prompt_templates'] ?? [];
    $template  = $templates[$template_id] ?? ($templates['default'] ?? []);

    // GEO 写作规则
    $geo_rules = $template['geo_writing_rules'] ?? WP_AI_GEO_DEFAULT_RULES;

    // 构建各个 Prompt 段落
    // --- 头部 ---
    $prompt  = "# 写作任务\n\n";
    $prompt .= "根据以下企业信息和 GEO（Generative Engine Optimization）写作规则，对原文进行专业优化重写。\n\n";
    $prompt .= "原标题：{$title}\n\n";
    $prompt .= "### 目标语言：{$language}\n\n";
    $prompt .= "## 任务清单\n\n";
    $prompt .= "1. **输出格式必须是 JSON 对象**，包含三个字段：`title`（优化后的标题）、`tags`（标签数组）、`content_html`（正文 HTML）。\n";
    $prompt .= "2. `title`: 基于原标题优化，使用用户真实会搜索的表述方式，长度 24-56 字符。如不确定可保留原标题。\n";
    $prompt .= "3. `tags`: 生成 3-5 个标签，反映文章核心关键词和主题。\n";
    $prompt .= "4. `content_html`: 必须是 WordPress 兼容的 HTML，不能使用 Markdown。**原文中的以下内容必须完整保留，不得删除或修改**：`<img>`（图片）、`<video>`（视频）、`<figure>`（图文容器）、`<table>`（表格）、`<a>`（链接）。且顺序和位置关系尽量保持与原文一致。\n";
    $prompt .= "5. 按「写作规则」中的 **8 段文章结构** 优化内容组织（摘要→原理→方案→数据→案例→FAQ→资源）。\n";
    $prompt .= "6. 优化语言表达：补充数据缺口、增加结构化元素（HTML 表格/列表/FAQ），但**核心事实和观点不能偏离原文**。\n";
    $prompt .= "7. 输出前执行「自检清单」逐项确认。\n\n";

    $prompt .= "---\n\n";

    // --- 原文内容 ---
    $prompt .= "## 原文内容（改写素材，请保留其中的图片/表格/视频标签）\n\n";
    $prompt .= "{$content}\n\n";
    $prompt .= "---\n\n";

    // --- 企业信息 ---
    $company_info = $this->get_company_info($template_id);
    $prompt .= "## 企业信息\n\n";
    $prompt .= $company_info ?: "（未设置企业信息）\n";
    $prompt .= "\n---\n\n";

    // --- 文章配图 ---
    $images = $this->get_images_from_content($content);
    if (!empty($images)) {
      $prompt .= "## 文章配图\n\n";
      $prompt .= "本文有以下图片，请在文章合适的位置引用它们。\n\n";
      foreach ($images as $img) {
        $prompt .= "- 「{$img['alt']}」 → {$img['url']}\n";
      }
      $prompt .= "\n引用规则（必须遵守）：\n";
      $prompt .= "1. 原文中的图片必须保留其原始 `<img>` 标签，**不得删除或修改图片 URL**\n";
      $prompt .= "2. 图片应放置在对应内容附近，并在正文中自然引用图片所展示的内容（例如「如下图所示，压辊表面的凹坑通常由砂石杂质造成」），而不是孤立插入图片\n";
      $prompt .= "3. 如需在新增位置插入图片，使用 `<img src=\"图片URL\" alt=\"描述\" />` HTML 格式\n";
      $prompt .= "4. 图片的 Alt 文本请根据上下文填写有意义的描述\n";
      $prompt .= "\n---\n\n";
    }

    // --- SEO 关键词 ---
    $seo_keywords = $this->get_seo_keywords($post_id);
    if (!empty($seo_keywords)) {
      $prompt .= "## SEO 关键词\n\n";
      $prompt .= "请在改写时重点围绕以下关键词进行优化：{$seo_keywords}\n\n";
      $prompt .= "---\n\n";
    }

    // --- 补充要求（来自侧边栏输入） ---
    $combined_extra = '';
    if (!empty($extra_requirements)) {
      $combined_extra .= $extra_requirements . "\n";
    }
    if (!empty($combined_extra)) {
      $prompt .= "## 补充要求\n\n";
      $prompt .= $combined_extra . "\n\n";
      $prompt .= "---\n\n";
    }

    // --- 输出格式强约束 ---
    $prompt .= "## 强制输出格式要求\n\n";
    $prompt .= "整个输出必须是一个 **JSON 对象**，不要包含任何其他文本或代码块标记。\n\n";
    $prompt .= "JSON 结构定义：\n\n";
    $prompt .= "```\n";
    $prompt .= "{\n";
    $prompt .= '  "title": "优化后的标题（字符串）",' . "\n";
    $prompt .= '  "tags": ["标签1", "标签2", "标签3"],' . "\n";
    $prompt .= '  "content_html": "文章正文 HTML（字符串）"' . "\n";
    $prompt .= "}\n";
    $prompt .= "```\n\n";
    $prompt .= "`content_html` 字段的格式要求：\n";
    $prompt .= "- 使用 `<h2>` 和 `<h3>` 作为章节标题（不要用 `##`）\n";
    $prompt .= "- 段落用 `<p>` 包裹\n";
    $prompt .= "- 列表用 `<ul><li>` 或 `<ol><li>`\n";
    $prompt .= "- 表格用 `<table><thead><tbody><tr><th><td>`\n";
    $prompt .= "- 不要使用任何 Markdown 格式（不要用 `---`、`**`、`##`、`` ` `` 等）\n";
    $prompt .= "- 原文已有的 `<img>`、`<video>`、`<figure>`、`<table>` 标签必须完整保留\n";
    $prompt .= "- 加粗用 `<strong>`，不要用 `**`\n";
    $prompt .= "- `content_html` 中不要包含文章标题\n\n";

    // --- 固定写作规则（第二~四部分）---
    $prompt .= $geo_rules;

    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][geo] Prompt 构建完成，模板=' . $template_id
        . '，图片=' . count($images)
        . '，SEO关键词=' . ($seo_keywords ? '有' : '无'));
    }

    return $prompt;
  }

  /**
   * 从文章 HTML 内容中提取所有图片 URL 和 Alt 文本。
   *
   * @param  string $content 文章内容 HTML
   * @return array<int, array{url: string, alt: string}>
   */
  public function get_images_from_content(string $content): array
  {
    $images = [];
    if (empty($content)) {
      return $images;
    }

    // 匹配 <img> 标签
    if (preg_match_all('/<img[^>]+>/i', $content, $matches)) {
      foreach ($matches[0] as $tag) {
        $url = '';
        $alt = '';
        if (preg_match('/src=["\']([^"\']+)["\']/i', $tag, $url_m)) {
          $url = $url_m[1];
        }
        if (preg_match('/alt=["\']([^"\']*)["\']/i', $tag, $alt_m)) {
          $alt = $alt_m[1];
        }
        if (!empty($url)) {
          $images[] = [
            'url' => $url,
            'alt' => $alt ?: __('未命名图片', 'wp-ai-publish'),
          ];
        }
      }
    }

    // 匹配 Gutenberg 图片块（wp:image / wp:media-text 等）
    if (preg_match_all('/<!--\s*wp:image\s+[^>]*{"id":[^}]+}|<!--\s*wp:image\s+\{"id":[^}]+}/i', $content, $block_matches)) {
      foreach ($block_matches[0] as $block) {
        if (preg_match('/"id":(\d+)/', $block, $id_m)) {
          $attachment_id = (int) $id_m[1];
          $src = wp_get_attachment_url($attachment_id);
          $alt_text = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
          if ($src && !$this->is_url_in_list($src, $images)) {
            $images[] = [
              'url' => $src,
              'alt' => $alt_text ?: __('未命名图片', 'wp-ai-publish'),
            ];
          }
        }
      }
    }

    // 去重（按 URL）
    $seen = [];
    $unique = [];
    foreach ($images as $img) {
      if (!in_array($img['url'], $seen, true)) {
        $seen[] = $img['url'];
        $unique[] = $img;
      }
    }

    return $unique;
  }

  /**
   * 获取企业信息（从指令模板中读取）。
   *
   * @param  string $template_id 指令模板 ID
   * @return string 结构化企业信息文本
   */
  public function get_company_info(string $template_id = 'default'): string
  {
    $templates = $this->config['prompt_templates'] ?? [];
    $template  = $templates[$template_id] ?? ($templates['default'] ?? []);

    // 优先使用模板中的 geo_company_info
    $info = $template['geo_company_info'] ?? '';

    if (!empty($info)) {
      return $info;
    }

    // 降级：从任务配置读取
    $tasks = $this->config['tasks'] ?? [];
    foreach ($tasks as $task) {
      $tpl_id = $task['prompt_template_id'] ?? '';
      if ($tpl_id === $template_id && !empty($task['geo']['company_info'])) {
        return $task['geo']['company_info'];
      }
    }

    // 再降级：从 site_info 中拼接一个基础版本
    $site_intro = $template['site_intro'] ?? get_bloginfo('name');
    if (!empty($site_intro)) {
      return "企业名称：{$site_intro}\n企业官网：" . get_bloginfo('url');
    }

    return '';
  }

  /**
   * 获取文章的 SEO 关键词（优先读取 Yoast / Rank Math）。
   *
   * @param  int $post_id 文章 ID
   * @return string 逗号分隔的关键词，如无则返回空字符串
   */
  public function get_seo_keywords(int $post_id): string
  {
    // Yoast SEO
    $yoast = get_post_meta($post_id, '_yoast_wpseo_focuskw', true);
    if (!empty($yoast)) {
      return (string) $yoast;
    }

    // Rank Math
    $rank_math = get_post_meta($post_id, 'rank_math_focus_keyword', true);
    if (!empty($rank_math)) {
      return (string) $rank_math;
    }

    // All in One SEO
    $aioseo = get_post_meta($post_id, '_aioseo_keywords', true);
    if (!empty($aioseo)) {
      return (string) $aioseo;
    }

    return '';
  }

  /**
   * 调用 AI API（复用核心引擎的 call_api）。
   *
   * @param  string $prompt 完整 Prompt
   * @return string|false   成功返回 AI 回复文本，失败返回 false
   */
  private function call_api(string $prompt): string|false
  {
    // 策略 1：复用核心引擎（通过 WordPress HTTP API）
    if ($this->core) {
      $result = $this->core->call_api($prompt, 0.85, 8000);
      if ($result !== false) {
        return $result;
      }
      wp_ai_publish_log('[DEBUG][geo] 核心引擎 API 调用失败，尝试直接调用');
    }

    // 策略 2：直接调用（仍走 WordPress HTTP API）
    $result = $this->direct_call_api($prompt);
    if ($result !== false) {
      return $result;
    }

    // 策略 3：cURL 直连（绕过 WordPress HTTP API 过滤器，防止被 AI 网关插件拦截）
    wp_ai_publish_log('[DEBUG][geo] 标准 HTTP API 失败，尝试 cURL 直连');
    return $this->curl_call_api($prompt);
  }

  /**
   * 直接调用 AI API（核心引擎不可用时的回退）。
   *
   * @param  string $prompt 完整 Prompt
   * @return string|false
   */
  private function direct_call_api(string $prompt): string|false
  {
    if (empty($this->config['api']['api_key'])) {
      return false;
    }

    $base_url = rtrim($this->config['api']['base_url'], '/');

    if (preg_match('/\/chat\/completions$/i', $base_url)) {
      $url = $base_url;
    } elseif (preg_match('/\/v1$/i', $base_url)) {
      $url = $base_url . '/chat/completions';
    } else {
      $url = $base_url . '/v1/chat/completions';
    }

    $body = [
      'model' => $this->config['api']['model'],
      'messages' => [
        ['role' => 'system', 'content' => 'You are a GEO (Generative Engine Optimization) content expert. Thoroughly rewrite industry articles by restructuring them per GEO best practices: 8-section structure, data-driven evidence, FAQ, AI-friendly citations. Output in the same language as the user\'s content.'],
        ['role' => 'user', 'content' => $prompt],
      ],
      'max_tokens' => 8000,
      'temperature' => 0.85,
    ];

    $args = [
      'headers' => [
        'Content-Type' => 'application/json',
        'Authorization' => 'Bearer ' . $this->config['api']['api_key'],
      ],
      'body' => wp_json_encode($body),
      'timeout' => 180,
    ];

    $attempt = 0;
    while ($attempt < 3) {
      $response = wp_remote_post($url, $args);

      if (is_wp_error($response)) {
        wp_ai_publish_log('[ERROR][geo] API request error: ' . $response->get_error_message());
        $attempt++;
        sleep(1);
        continue;
      }

      $code = wp_remote_retrieve_response_code($response);
      $body_resp = wp_remote_retrieve_body($response);

      if ($code !== 200 && $code !== 201) {
        wp_ai_publish_log("[ERROR][geo] API 返回 HTTP {$code}: {$body_resp}");
        $attempt++;
        sleep(1);
        continue;
      }

      $data = json_decode($body_resp, true);
      if (isset($data['choices'][0]['message']['content'])) {
        return $data['choices'][0]['message']['content'];
      }

      wp_ai_publish_log('[ERROR][geo] API 响应缺少 content 字段: ' . $body_resp);
      return false;
    }

    return false;
  }

  /**
   * 使用原生 cURL 调用 AI API（绕过 WordPress HTTP API 过滤器）。
   *
   * 当 WordPress HTTP API 被其他插件的 http_request_args / pre_http_request
   * 过滤器拦截时，此方法作为最终 fallback，使用 PHP 原生 cURL 直连。
   *
   * @param  string $prompt 完整 Prompt
   * @return string|false
   */
  private function curl_call_api(string $prompt): string|false
  {
    if (!function_exists('curl_init')) {
      wp_ai_publish_log('[ERROR][geo] cURL 不可用，无法直连 API');
      return false;
    }

    $base_url = rtrim($this->config['api']['base_url'], '/');

    if (preg_match('/\/chat\/completions$/i', $base_url)) {
      $url = $base_url;
    } elseif (preg_match('/\/v1$/i', $base_url)) {
      $url = $base_url . '/chat/completions';
    } else {
      $url = $base_url . '/v1/chat/completions';
    }

    $body = [
      'model' => $this->config['api']['model'],
      'messages' => [
        ['role' => 'system', 'content' => 'You are a GEO (Generative Engine Optimization) content expert. Thoroughly rewrite industry articles by restructuring them per GEO best practices: 8-section structure, data-driven evidence, FAQ, AI-friendly citations. Output in the same language as the user\'s content.'],
        ['role' => 'user', 'content' => $prompt],
      ],
      'max_tokens' => 8000,
      'temperature' => 0.85,
    ];

    $json_body = wp_json_encode($body);
    if (!$json_body) {
      return false;
    }

    $ch = curl_init();
    curl_setopt_array($ch, [
      CURLOPT_URL            => $url,
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_POST           => true,
      CURLOPT_POSTFIELDS     => $json_body,
      CURLOPT_TIMEOUT        => 180,
      CURLOPT_CONNECTTIMEOUT => 30,
      CURLOPT_HTTPHEADER     => [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $this->config['api']['api_key'],
        'User-Agent: WP-AI-GEO/1.0',
      ],
    ]);

    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);

    if ($response === false || !empty($curl_error)) {
      wp_ai_publish_log('[ERROR][geo] cURL 请求失败: ' . $curl_error);
      return false;
    }

    if ($http_code !== 200 && $http_code !== 201) {
      wp_ai_publish_log("[ERROR][geo] cURL API 返回 HTTP {$http_code}: " . mb_substr($response, 0, 500));
      return false;
    }

    $data = json_decode($response, true);
    if (isset($data['choices'][0]['message']['content'])) {
      $text = $data['choices'][0]['message']['content'];
      wp_ai_publish_log('[DEBUG][geo] cURL API 调用成功，返回长度=' . strlen($text));
      return $text;
    }

    wp_ai_publish_log('[ERROR][geo] cURL API 响应缺少 content 字段: ' . mb_substr($response, 0, 500));
    return false;
  }

  /**
   * 净化 AI 返回的 HTML 内容。
   *
   * @param  string $html AI 返回的原始 HTML
   * @return string 净化后的 HTML
   */
  private function normalize_result_html(string $html): string
  {
    // 1. 移除 JSON 包装
    $html = preg_replace('/^\s*\{[^{}]*"content_html"\s*:\s*"/i', '', $html);
    $html = preg_replace('/"\s*\}\s*$/', '', $html);

    // 2. 移除 Markdown 代码块包裹
    $html = preg_replace('/^```(?:html|markdown)?\s*/i', '', $html);
    $html = preg_replace('/\s*```$/', '', $html);

    // 3. 移除 h1 标签（保留其内部内容）
    $html = preg_replace('/<\/?h1[^>]*>/i', '', $html);

    // 4. 移除 Markdown 风格的 `---` 分隔线
    $html = preg_replace('/^[\s-]{3,}$/m', '', $html);
    $html = preg_replace('/\n[\s]*---[\s]*\n/', "\n", $html);

    // 5. 移除 AI 可能误输出的标题重复行
    $html = preg_replace('/^(文章)?标题[：:].*[\r\n]+/im', '', $html);
    $html = preg_replace('/^Title[：:].*[\r\n]+/im', '', $html);
    $html = preg_replace('/^\d{4}\/\d{2}\/\d{2}[\r\n]+/', '', $html); // 日期行

    // 6. 将 Markdown 粗体/斜体转为 HTML
    $html = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $html);
    $html = preg_replace('/__(.+?)__/', '<strong>$1</strong>', $html);
    $html = preg_replace('/\*(.+?)\*/', '<em>$1</em>', $html);

    // 7. 将裸 Markdown 列表行转为 HTML
    $html = preg_replace('/^[\s]*[-*+][\s]+(.+)$/m', '<li>$1</li>', $html);
    if (preg_match('/(<li>.*<\/li>)/s', $html)) {
      $html = preg_replace('/((?:<li>.*?<\/li>\s*)+)/', '<ul>$1</ul>', $html);
    }

    // 8. 使用 WordPress wp_kses 过滤允许的 HTML 标签
    $allowed_html = wp_kses_allowed_html('post');
    // 扩展多媒体的标签
    $allowed_html['video'] = ['src' => true, 'controls' => true, 'width' => true, 'height' => true, 'poster' => true, 'autoplay' => true, 'loop' => true, 'muted' => true];
    $allowed_html['source'] = ['src' => true, 'type' => true];
    $allowed_html['figure'] = ['class' => true, 'style' => true];
    $allowed_html['figcaption'] = ['class' => true];
    $allowed_html['iframe'] = ['src' => true, 'width' => true, 'height' => true, 'frameborder' => true, 'allowfullscreen' => true];
    $html = wp_kses($html, $allowed_html);

    // 9. 清理多余空白
    $html = preg_replace('/\n{3,}/', "\n\n", $html);
    $html = preg_replace('/\s+$/', '', $html);

    return trim($html);
  }

  /**
   * 从 AI 返回文本中提取检测评分 JSON。
   *
   * @param  string $text AI 返回原始文本
   * @return array|null 解析成功返回评分数组，失败返回 null
   */
  private function extract_inspect_json(string $text): ?array
  {
    // 尝试直接解析
    $data = json_decode($text, true);
    if (is_array($data) && isset($data['overall_score'])) {
      return $data;
    }

    // 尝试提取 JSON 代码块
    if (preg_match('/```(?:json)?\s*(\{[\s\S]*?\})\s*```/', $text, $m)) {
      $data = json_decode($m[1], true);
      if (is_array($data) && isset($data['overall_score'])) {
        return $data;
      }
    }

    // 尝试提取最外层大括号
    if (preg_match('/\{[\s\S]*"overall_score"[\s\S]*\}/', $text, $m)) {
      $data = json_decode($m[0], true);
      if (is_array($data)) {
        return $data;
      }
    }

    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][geo] 检测 JSON 解析失败，原始长度=' . strlen($text)
        . ' 前200字符=' . mb_substr($text, 0, 200));
    }

    return null;
  }

  /**
   * 检查 URL 是否已在图片列表中（去重辅助）。
   *
   * @param  string   $url    要检查的 URL
   * @param  array    $images 图片列表
   * @return bool
   */
  private function is_url_in_list(string $url, array $images): bool
  {
    foreach ($images as $img) {
      if (isset($img['url']) && $img['url'] === $url) {
        return true;
      }
    }
    return false;
  }
}
