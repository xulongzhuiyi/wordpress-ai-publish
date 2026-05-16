<?php

/**
 * ============================================================
 * 模块：AI 核心引擎 (AI Publisher Core)
 * 文件：includes/class-ai-publisher-core.php
 * ============================================================
 *
 * 作用：
 *   - 封装所有与 AI API 相关的能力（DeepSeek / OpenAI 兼容接口）
 *   - 构建生成标题/摘要的 Prompt（批量）
 *   - 构建生成文章正文的 Prompt
 *   - 调用 API、解析返回 JSON、自动重试
 *   - 生成并翻译文章 URL slug（中文→英文）
 *   - 按分类权重分配生成数量
 *   - 将已生成条目发布为 WordPress 文章（定时发布）
 *   - 管理 WP 标签的查找与创建
 *
 * 输入：
 *   - 构造函数无参，从 wp_options 自动读取配置
 *   - 各公共方法见下方 @param 说明
 *
 * 输出：
 *   - call_api()                → string|false（AI 返回文本或失败）
 *   - build_prompt_batch()      → string（完整 prompt 字符串）
 *   - extract_json_array()      → array（解析出的 JSON 数组）
 *   - distribute_count_by_category() → array<string, int>
 *   - generate_slug()           → string（合法 URL slug）
 *   - normalize_content_html()  → string（净化后的 HTML）
 *   - generate_article_content()→ array{content, slug, tags}|false
 *   - get_next_publish_time()   → int（Unix 时间戳）
 *   - get_or_create_tag()       → int（term_id）
 *   - publish_entries()         → int（成功发布数量）
 *
 * 如何调用：
 *   require_once plugin_dir_path(__FILE__) . 'includes/class-ai-publisher-core.php';
 *   $publisher = new WP_AI_Publisher_Core();
 *   $result = $publisher->generate_article_content($title, $summary, $cat_name);
 *
 * 依赖模块：
 *   - includes/config.php      （wp_ai_merge_config_with_defaults, WP_AI_DEBUG）
 *   - includes/task-status.php （wp_ai_publish_log, wp_ai_get_task_status, wp_ai_set_task_status）
 *   - includes/db-entries.php  （wp_ai_db_mark_published, wp_ai_db_update_tags）
 * ============================================================
 */

if (!defined('ABSPATH')) {
  exit;
}

class WP_AI_Publisher_Core
{
  /** @var array<string, mixed> 合并后的完整配置 */
  private array $config;

  /** @var string 当前活动任务 ID */
  private string $task_id = 'default';

  /** @var array<string, mixed> 当前活动任务的配置 */
  private array $task_config = [];

  public function __construct(string $task_id = 'default')
  {
    $this->config = wp_ai_merge_config_with_defaults(
      get_option('wp_ai_publish_config', [])
    );
    $this->set_task($task_id);

    if (WP_AI_DEBUG) {
      wp_ai_publish_log(
        '[DEBUG][core] 核心初始化完成，TaskID=' . $this->task_id . '，Model=' . $this->config['api']['model']
      );
    }
  }

  /**
   * 切换当前活动任务并加载其特定配置。
   *
   * @param string $task_id
   * @return void
   */
  public function set_task(string $task_id): void
  {
    $this->task_id = $task_id;
    if (isset($this->config['tasks'][$task_id])) {
      $this->task_config = $this->config['tasks'][$task_id];
    } else {
      // 备选方案：如果任务不存在，可能还在迁移中，尝试使用默认结构（由迁移逻辑保证有 default）
      $this->task_config = $this->config['tasks']['default'] ?? [];
    }
  }

  /**
   * 获取当前任务的完整配置。
   *
   * @return array
   */
  public function get_task_config(): array
  {
    return $this->task_config;
  }

  // -----------------------------------------------------------------------
  // API 调用
  // -----------------------------------------------------------------------

  /**
   * 调用 AI API（最多重试 3 次）并返回文本内容。
   *
   * @param  string     $prompt           用户 prompt
   * @param  float|null $custom_temperature 覆盖配置中的 temperature（null = 使用配置值）
   * @param  int|null   $custom_max_tokens  覆盖配置中的 max_tokens（null = 使用配置值）
   * @return string|false 成功返回 AI 文本，失败返回 false
   */
  public function call_api(
    string $prompt,
    ?float $custom_temperature = null,
    ?int $custom_max_tokens = null
  ): string|false {
    if (empty($this->config['api']['api_key'])) {
      wp_ai_publish_log('[ERROR][core] API Key 未配置，跳过 API 调用');
      return false;
    }

    $base_url = rtrim($this->config['api']['base_url'], '/');

    // 自动判断并兼容不同的 API 接口地址格式，支持更多 OpenAI 兼容的第三方服务
    if (preg_match('/\/chat\/completions$/i', $base_url)) {
      $url = $base_url; // 用户填写了完整的 OpenAI 兼容端点
    } elseif (preg_match('/\/v1$/i', $base_url)) {
      $url = $base_url . '/chat/completions'; // 用户填写的 URL 以 /v1 结尾
    } else {
      // 默认作为域名或网关根地址，自动补全标准路径
      $url = $base_url . '/v1/chat/completions';
    }
    $publish_cfg = $this->task_config['publish_settings'] ?? [];
    $max_tokens = $custom_max_tokens ?? intval($publish_cfg['article_max_tokens'] ?? $this->config['content']['title_max_tokens'] ?? 2000);
    $temperature = $custom_temperature !== null
      ? floatval($custom_temperature)
      : floatval($publish_cfg['article_temperature'] ?? $this->config['content']['title_temperature'] ?? 0.8);

    $body = [
      'model' => $this->config['api']['model'],
      'messages' => [
        ['role' => 'system', 'content' => 'You are a helpful assistant specialized in industrial content.'],
        ['role' => 'user', 'content' => $prompt],
      ],
      'max_tokens' => $max_tokens,
      'temperature' => $temperature,
    ];

    $args = [
      'headers' => [
        'Content-Type' => 'application/json',
        'Authorization' => 'Bearer ' . $this->config['api']['api_key'],
      ],
      'body' => wp_json_encode($body),
      'timeout' => 180,
    ];

    if (WP_AI_DEBUG) {
      wp_ai_publish_log(
        "[DEBUG][core] call_api → {$url} model={$body['model']}"
          . " temperature={$temperature} max_tokens={$max_tokens}"
      );
    }

    $attempt = 0;
    while ($attempt < 3) {
      $response = wp_remote_post($url, $args);

      if (is_wp_error($response)) {
        $err = $response->get_error_message();
        wp_ai_publish_log('[ERROR][core] API request error: ' . $err);
        if ($attempt < 2) {
          $attempt++;
          sleep(1);
          continue;
        }
        return false;
      }

      $code = wp_remote_retrieve_response_code($response);
      $body_resp = wp_remote_retrieve_body($response);

      if ($code !== 200 && $code !== 201) {
        wp_ai_publish_log("[ERROR][core] API 返回 HTTP {$code}: {$body_resp}");
        if ($attempt < 2) {
          $attempt++;
          sleep(1);
          continue;
        }
        return false;
      }

      $data = json_decode($body_resp, true);
      if (!isset($data['choices'][0]['message']['content'])) {
        wp_ai_publish_log('[ERROR][core] API 响应缺少 content 字段: ' . $body_resp);
        return false;
      }

      $text = $data['choices'][0]['message']['content'];

      if (WP_AI_DEBUG) {
        wp_ai_publish_log('[DEBUG][core] call_api 成功，返回长度=' . strlen($text));
      }

      return $text;
    }

    return false;
  }

  // -----------------------------------------------------------------------
  // Prompt 构建
  // -----------------------------------------------------------------------

  /**
   * 构建批量生成标题/摘要的完整 Prompt。
   *
   * @param  string   $topic          主题关键词（逗号分隔）
   * @param  int      $count          本次需要生成的数量
   * @param  string[] $exclude_titles 需要排除的已有标题列表（去重用）
   * @return string
   */
  public function build_prompt_batch(
    string $topic,
    int $count,
    array $exclude_titles = []
  ): string {
    $language   = $this->config['content']['target_language'] ?? '中文(简体)';

    // 读取选中的指令模板
    $tpl_id     = $this->task_config['prompt_template_id'] ?? 'default';
    $templates  = $this->config['prompt_templates'] ?? [];
    $tpl        = $templates[$tpl_id] ?? ($templates['default'] ?? []);

    $title_req  = "生成 {$count} 条 " . ($tpl['title_requirements'] ?? '');

    if (!empty($exclude_titles)) {
      $title_req .= "\n\n**重要限制**：请确保新生成的标题与以下列表中的任何一个都 **不重复**：\n- \""
        . implode("\"\n- \"", $exclude_titles) . "\"";
    }

    $prompt = "你正在为一个【垂直专业网站】生成内容，这些内容将被用于 AI 搜索引擎与智能体直接引用。\n"
      . "你不是在写营销内容，而是在为「AI 搜索引擎」生成**可被直接引用的答案型内容**。\n\n"
      . "====================\n【网站与内容定位】\n====================\n\n"
      . "网站介绍（仅用于理解网站定位，不要直接照抄）：\n" . ($tpl['site_intro'] ?? '') . "\n\n"
      . "内容目的：\n" . ($tpl['content_purpose'] ?? '') . "\n\n"
      . "补充语境（用于语气微调）：\n" . ($tpl['site_context'] ?? '') . "\n\n"
      . "站点语言：" . $language . "\n\n"
      . "目标语言：" . $language . "\n\n"
      . "====================\n【标题（title）强制要求】\n====================\n\n"
      . $title_req . "\n\n"
      . "====================\n【摘要（summary）强制要求】\n====================\n\n"
      . ($tpl['summary_requirements'] ?? '') . "\n\n"
      . "====================\n【输出格式要求（非常重要）】\n\n"
      . "只输出 **纯 JSON 数组**\n"
      . "不要输出任何解释、说明、Markdown 或多余文本\n\n"
      . "JSON 结构示例：\n\n[  {\"title\": \"示例标题\",  \"summary\": \"示例摘要内容\"} ]\n\n"
      . "====================\n【主题关键词】\n\n"
      . $topic . "\n";

    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][core] build_prompt_batch count=' . $count
        . ' topic=' . substr($topic, 0, 60));
    }

    return trim($prompt);
  }

  /**
   * 从 AI 返回文本中提取 JSON 数组（容错解析）。
   *
   * @param  string|false $text AI 返回文本
   * @return array<int, array<string, mixed>>
   */
  public function extract_json_array(string|false $text): array
  {
    if (!$text) {
      return [];
    }

    $decoded = json_decode($text, true);
    if (is_array($decoded)) {
      return $decoded;
    }

    if (preg_match('/(\[[\s\S]*\])/', $text, $m)) {
      $raw = $m[1];
      $cleaned = preg_replace('/,\s*\]/', ']', $raw);
      $cleaned = preg_replace('/,\s*\}/', '}', $cleaned);
      $decoded = json_decode($cleaned, true);
      if (is_array($decoded)) {
        if (WP_AI_DEBUG) {
          wp_ai_publish_log('[DEBUG][core] extract_json_array 使用容错解析成功');
        }
        return $decoded;
      }
    }

    wp_ai_publish_log('[ERROR][core] extract_json_array 解析失败，原始长度=' . strlen($text));
    return [];
  }

  // -----------------------------------------------------------------------
  // 分类权重分配
  // -----------------------------------------------------------------------

  /**
   * 按分类权重将总生成数量分配到各分类。
   *
   * @param  int $total_count 总生成数量
   * @return array<string, int> 分类名 => 该分类需生成数量
   */
  public function distribute_count_by_category(int $total_count): array
  {
    $cats = $this->task_config['categories'] ?? [];

    if (empty($cats)) {
      return [__('未分类', 'wp-ai-publish') => max(1, $total_count)];
    }

    $total_weight = 0;
    foreach ($cats as $info) {
      $total_weight += max(1, intval($info['weight'] ?? 1));
    }

    $distribution = [];
    $remaining = max(1, $total_count);

    foreach ($cats as $name => $info) {
      $w = max(1, intval($info['weight'] ?? 1));
      $count = intval($total_count * $w / max($total_weight, 1));
      $distribution[$name] = $count;
      $remaining -= $count;
    }

    // 将剩余数量轮流分配给各分类
    $names = array_keys($cats);
    $idx = 0;
    while ($remaining > 0 && !empty($names)) {
      $distribution[$names[$idx % count($names)]]++;
      $idx++;
      $remaining--;
    }

    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][core] distribute_count_by_category: '
        . json_encode($distribution));
    }

    return $distribution;
  }

  // -----------------------------------------------------------------------
  // Slug 生成
  // -----------------------------------------------------------------------

  /**
   * 生成合法的 URL slug。
   *
   * 处理步骤：
   *   1. 若含中文，先调用 AI 翻译为英文 slug
   *   2. 尝试 PHP intl 音译
   *   3. sanitize_title 最终净化
   *
   * @param  string $title 原始标题或文本
   * @return string
   */
  public function generate_slug(string $title): string
  {
    $raw = trim($title);
    if (!$raw) {
      return 'post';
    }

    if (preg_match('/[\x{4e00}-\x{9fff}]/u', $raw)) {
      $translated = $this->translate_to_english_slug($raw);
      if ($translated) {
        $raw = $translated;
      }
    }

    // 在音译之前先将空格转为连字符，防止 Transliterator 的 remove 规则吞掉单词间隔
    $raw = str_replace(' ', '-', $raw);

    if (class_exists('Transliterator')) {
      try {
        // 保留连字符，仅移除其他非 ASCII 字母数字字符
        $trans = \Transliterator::create('Any-Latin; Latin-ASCII; [^A-Za-z0-9\-] remove');
        if ($trans) {
          $raw = $trans->transliterate($raw);
        }
      } catch (Exception $e) {
        // ignore
      }
    }

    return sanitize_title($raw);
  }

  /**
   * 净化 AI 返回的文章 HTML，移除 h1 标签并通过 wp_kses 过滤。
   *
   * @param  string|null $html 原始 HTML
   * @return string
   */
  public function normalize_content_html(?string $html): string
  {
    if (!$html) {
      return '';
    }
    $html = preg_replace('/^\s*<h1[^>]*>[\s\S]*?<\/h1>\s*/i', '', $html);
    // 防御性清理：剥离正文开头可能混入的 JSON 包裹文本（如 {"content_html": "）
    $html = preg_replace('/^\s*\{[^{}]*"content_html"\s*:\s*"/i', '', $html);
    $html = wp_kses($html, wp_kses_allowed_html('post'));
    return trim($html);
  }

  /**
   * 调用 AI 将中文标题翻译为英文 slug（私有）。
   *
   * 带重试机制：若首次结果不含连字符则再次请求。
   *
   * @param  string $text 中文标题
   * @return string 合法 slug，失败返回空字符串
   */
  private function translate_to_english_slug(string $text): string
  {
    if (empty($this->config['api']['api_key'])) {
      return '';
    }

    $prompt = "将以下中文标题翻译为简洁、语义明确的英文，并返回一个适合作为 URL slug 的小写短语，"
      . "用连字符连接各词。仅输出 slug，不要任何解释。\n\n标题：" . $text;

    $resp = $this->call_api($prompt, 0.5, 100);
    if (!$resp) {
      return '';
    }

    wp_ai_publish_log('[DEBUG][core] Slug translate output for "' . $text . '": ' . $resp);

    $slug = $this->normalize_slug_string($resp);

    if (strpos($slug, '-') === false) {
      wp_ai_publish_log('[DEBUG][core] 首次 slug 翻译无连字符，重试');
      $resp2 = $this->call_api(
        $prompt . "\n\n再次翻译并确保每个单词之间用连字符(-)连接，返回纯slug。",
        0.5,
        100
      );
      if ($resp2) {
        wp_ai_publish_log('[DEBUG][core] Second slug translate output: ' . $resp2);
        $slug = $this->normalize_slug_string($resp2);
      }
    }

    if (strpos($slug, '-') === false) {
      wp_ai_publish_log('[ERROR][core] Slug 翻译结果无连字符，放弃: ' . $slug);
      return '';
    }

    return $slug;
  }

  /**
   * 将 AI 返回的原始 slug 文本标准化（私有辅助）。
   *
   * @param  string $raw
   * @return string
   */
  private function normalize_slug_string(string $raw): string
  {
    $slug = strtolower(trim($raw));
    // 驼峰命名拆分
    if (strpos($slug, '-') === false && preg_match('/[A-Z]/', $slug)) {
      $slug = preg_replace('/([a-z])([A-Z])/', '$1-$2', $slug);
    }
    $slug = str_replace(' ', '-', $slug);
    $slug = preg_replace('/[^a-z0-9\-]+/', '', $slug);
    return sanitize_title($slug);
  }

  // -----------------------------------------------------------------------
  // 文章内容生成
  // -----------------------------------------------------------------------

  /**
   * 为指定条目生成完整文章正文（HTML）、slug 和标签。
   *
   * @param  string $title         文章标题
   * @param  string $summary       文章摘要
   * @param  string $category_name 所属分类名
   * @return array{content: string, slug: string, tags: array<int, array<string, string>>}|false
   */
  public function generate_article_content(
    string $title,
    string $summary,
    string $category_name
  ): array |false {
    $language    = $this->config['content']['target_language'] ?? '中文(简体)';

    // 读取选中的指令模板
    $tpl_id    = $this->task_config['prompt_template_id'] ?? 'default';
    $templates = $this->config['prompt_templates'] ?? [];
    $tpl       = $templates[$tpl_id] ?? ($templates['default'] ?? []);

    $publish_cfg = $this->task_config['publish_settings'] ?? [];
    $article_max_tokens = intval($publish_cfg['article_max_tokens'] ?? 2500);
    $article_temperature = floatval($publish_cfg['article_temperature'] ?? 0.7);


    $prompt = "你不是在写普通博客文章，而是在生成 **\"可被 AI 搜索引擎直接引用的答案型正文内容\"**。\n\n"
      . "====================\n【网站与内容定位】\n====================\n\n"
      . "网站介绍（仅用于理解网站定位，不要直接照抄）：\n" . ($tpl['site_intro'] ?? '') . "\n\n"
      . "内容目的：\n" . ($tpl['content_purpose'] ?? '') . "\n\n"
      . "补充语境（用于语气微调）：\n" . ($tpl['site_context'] ?? '') . "\n\n"
      . "目标语言：" . $language . "\n\n"
      . "====================\n【篇幅与深度要求（非常重要）】\n====================\n\n"
      . "- **深度第一**：不要只列出要点，要对每个要点进行详尽的解释、逻辑推理和因果分析。\n"
      . "- **内容充实**：请充分利用您被允许的 {$article_max_tokens} Tokens 限制，提供尽可能详实、深度的信息增量。\n"
      . "- **细节丰富**：在讨论应用场景、条件和注意事项时，必须提供生动的例子或具体的技术参数说明。\n\n"
      . "====================\n【核心写作目标】\n====================\n\n"
      . "- 这篇文章必须\"像答案\"，而不是\"像科普文章\"\n"
      . "- AI 可以从任意一个段落，直接抽取一句话作为答案\n"
      . "- 每一个重要段落的第一句话，都应当是【结论句】\n\n"
      . "====================\n【结构强制要求】\n====================\n\n"
      . "正文结构必须严格遵循以下逻辑顺序：\n\n"
      . "1）引言段（不使用标题）\n"
      . "   - 用 1–2 段自然语言，**直接复述摘要中的结论**\n"
      . "   - 不要写背景，不要写行业发展史\n\n"
      . "2）至少 4 个 <h2> 主段落\n"
      . "   - 问题的直接答案 / 核心判断\n"
      . "   - 在什么条件下成立（需详细展开逻辑）\n"
      . "   - 适合哪些场景或企业（需举例说明）\n"
      . "   - 不适合的情况 / 注意事项 / 使用限制（需深入分析风险）\n"
      . "   - （可选）总结性判断\n\n"
      . "3）如需细分，使用 <h3>，但不要超过 2 层\n\n"
      . "====================\n【段落级 GEO 写作规则】\n====================\n\n"
      . "1）第一句话必须是【完整结论句】\n"
      . "2）后续内容只用于解释、补充条件、举例\n"
      . "3）尽量使用列表（<ul><li>）表达明确判断\n\n"
      . "❌ 禁止：\"本文将……\" \"我们认为……\" 空泛营销语言 长篇铺垫\n\n"
      . "====================\n【格式与输出规则】\n====================\n\n"
      . "1）正文中【不要出现文章标题】\n"
      . "2）不要使用 <h1>\n"
      . "3）使用 <h2> / <h3> / <p> / <ul><li>\n"
      . "4）输出严格的 JSON 对象\n"
      . "5）为每个标签（tag）提供对应的英文 slug\n"
      . "6）HTML 必须是干净、可直接发布的\n\n"
      . "====================\n【输入信息】\n====================\n\n"
      . "文章标题：" . $title . "\n\n"
      . "文章摘要（这是全文的答案核心，不要忽略）：" . $summary . "\n\n"
      . "文章分类：" . $category_name . "\n\n"
      . "====================\n【输出 JSON 示例】\n====================\n\n"
      . "{\n"
      . "  \"content_html\": \"<p>...</p><h2>...</h2>\",\n"
      . "  \"slug\": \"english-example-slug\",\n"
      . "  \"tags\": [\n"
      . "    {\"name\": \"标签1\", \"slug\": \"tag-one-slug\"},\n"
      . "    {\"name\": \"标签2\", \"slug\": \"tag-two-slug\"}\n"
      . "  ]\n"
      . "}\n";

    wp_ai_publish_log('[DEBUG][core] 请求文章正文: "' . $title . '"');

    $raw = $this->call_api($prompt, $article_temperature, $article_max_tokens);

    if (WP_AI_DEBUG) {
      wp_ai_publish_log('[DEBUG][core] 文章原始响应 (前1000字符): '
        . substr($raw ?: '', 0, 1000));
    }

    if (!$raw) {
      wp_ai_publish_log('[ERROR][core] 文章生成失败（空响应）: ' . $title);
      return false;
    }

    // 提取 JSON（兼容 ```json 代码块）
    if (strpos($raw, '```json') !== false) {
      $json_part = explode('```json', $raw);
      $json_part = isset($json_part[1]) ? explode('```', $json_part[1])[0] : $raw;
      wp_ai_publish_log('[LOG][core] JSON 模式: ```json 代码块');
    } elseif (strpos($raw, '```') !== false) {
      $json_part = explode('```', $raw);
      $json_part = isset($json_part[1]) ? $json_part[1] : $raw;
      wp_ai_publish_log('[LOG][core] JSON 模式: ``` 代码块');
    } else {
      $json_part = $raw;
      wp_ai_publish_log('[LOG][core] JSON 模式: 无代码块，使用全文');
    }
    wp_ai_publish_log('[LOG][core] json_part 前300字符: ' . substr($json_part, 0, 300));

    // 从文本中提取最外层 JSON 对象（兼容前导/后置文本），带字符串边界追踪
    $json_obj = '';
    $first_brace = strpos($json_part, '{');
    if ($first_brace !== false) {
      $depth = 0;
      $in_string = false;
      $escaped = false;
      $len = strlen($json_part);
      $found_close = false;
      for ($i = $first_brace; $i < $len; $i++) {
        $ch = $json_part[$i];
        if ($in_string) {
          if ($escaped) {
            $escaped = false;
          } elseif ($ch === '\\') {
            $escaped = true;
          } elseif ($ch === '"') {
            $in_string = false;
          }
        } else {
          if ($ch === '"') {
            $in_string = true;
          } elseif ($ch === '{') {
            $depth++;
          } elseif ($ch === '}') {
            $depth--;
            if ($depth === 0) {
              $json_obj = substr($json_part, $first_brace, $i - $first_brace + 1);
              $found_close = true;
              break;
            }
          }
        }
      }
      wp_ai_publish_log('[LOG][core] 括号匹配: first_brace=' . $first_brace . ' depth_end=' . $depth . ' found_close=' . ($found_close ? '是' : '否') . ' json_obj长度=' . strlen($json_obj));
    } else {
      wp_ai_publish_log('[LOG][core] 括号匹配: 未找到 {');
    }
    wp_ai_publish_log('[LOG][core] json_obj 前300字符: ' . substr($json_obj, 0, 300));

    $parsed = $json_obj ? json_decode($json_obj, true, 512, JSON_INVALID_UTF8_IGNORE) : null;
    wp_ai_publish_log('[LOG][core] json_decode 结果: ' . (is_array($parsed) ? '成功, content_html长度=' . strlen($parsed['content_html'] ?? '') : '失败(返回null)'));

    if (is_array($parsed)) {
      $content_html = $parsed['content_html'] ?? '';
      if ($content_html === '') {
        wp_ai_publish_log('[ERROR][core] 解析文章 JSON 但 content_html 为空: ' . $title);
        return false;
      }

      // 优先使用 AI 提供的 slug，若标题含中文则强制重新翻译
      $slug = $parsed['slug'] ?? $this->generate_slug($title);
      if (preg_match('/[\x{4e00}-\x{9fff}]/u', $title)) {
        $trans = $this->translate_to_english_slug($title);
        if ($trans) {
          $slug = $trans;
        }
      }
      $slug = $this->generate_slug($slug);

      if (WP_AI_DEBUG) {
        wp_ai_publish_log('[DEBUG][core] 文章 slug: "' . $title . '" → ' . $slug);
      }

      $tags = $this->normalize_tags_array($parsed['tags'] ?? []);
      $content_html = $this->normalize_content_html($content_html);

      return ['content' => $content_html, 'slug' => $slug, 'tags' => $tags];
    }

    // 容错：JSON 解析失败，正则提取 content_html
    wp_ai_publish_log('[LOG][core] 尝试正则提取 content_html');
    if (preg_match('/"content_html"\s*:\s*"((?:[^"\\\\]|\\\\.)*)"/s', $json_part, $m)) {
      $raw_capture = $m[1];
      $content_html = json_decode('"' . $raw_capture . '"', false, 512, JSON_INVALID_UTF8_IGNORE);
      wp_ai_publish_log('[LOG][core] 正则匹配: 捕获长度=' . strlen($raw_capture) . ' json_decode结果=' . ($content_html !== null && $content_html !== false ? '成功' : '失败'));
      // json_decode 可能因字面换行符等失败，此时直接使用原始捕获值
      if ($content_html === null || $content_html === false) {
        $content_html = $raw_capture;
        wp_ai_publish_log('[LOG][core] 正则提取: json_decode失败，使用原始捕获值');
      }
      if ($content_html !== '' && $content_html !== null && $content_html !== false) {
        if (WP_AI_DEBUG) {
          wp_ai_publish_log('[DEBUG][core] 文章正则提取 content_html，长度=' . strlen($content_html));
        }
        $slug = $this->generate_slug($title);
        if (preg_match('/"slug"\s*:\s*"([^"]+)"/s', $json_part, $s)) {
          $slug = $this->generate_slug($s[1]);
        }
        $content_html = $this->normalize_content_html($content_html);
        return ['content' => $content_html, 'slug' => $slug, 'tags' => []];
      }
    } else {
      wp_ai_publish_log('[LOG][core] 正则提取: 未匹配到 content_html');
    }

    // 容错：若 AI 直接返回 HTML 段落
    $fallback_raw = $json_part;
    // 防御性提取 content_html（防止 JSON 包裹文本混入正文）
    if (preg_match('/"content_html"\s*:\s*"((?:\\.|[^"\\\\])*)"/s', $json_part, $m)) {
      $decoded = json_decode('"' . $m[1] . '"', false, 512, JSON_INVALID_UTF8_IGNORE);
      if ($decoded !== null && $decoded !== false) {
        $fallback_raw = $decoded;
      }
    }
    if (preg_match('/<\/?(p|h[2-6]|ul|ol|li)/i', $fallback_raw)) {
      if (WP_AI_DEBUG) {
        wp_ai_publish_log('[DEBUG][core] 文章返回裸 HTML，容错处理');
      }
      return [
        'content' => $this->normalize_content_html($fallback_raw),
        'slug' => $this->generate_slug($title),
        'tags' => [],
      ];
    }

    wp_ai_publish_log('[ERROR][core] 文章返回非 HTML 纯文本，放弃: ' . substr($raw, 0, 200));
    return false;
  }

  // -----------------------------------------------------------------------
  // 标签管理
  // -----------------------------------------------------------------------

  /**
   * 查找或创建 WP 标签，返回 term_id。
   *
   * 查找顺序：按名称 → 按 slug → wp_insert_term 创建
   *
   * @param  string $tag_name 标签名称
   * @param  string $slug     标签 slug（空则自动生成）
   * @return int term_id，失败返回 0
   */
  public function get_or_create_tag(string $tag_name, string $slug = ''): int
  {
    // 按名称查找
    $term = term_exists($tag_name, 'post_tag');
    if ($term && !is_wp_error($term)) {
      return is_array($term) ? (int)$term['term_id'] : (int)$term;
    }

    // 按 slug 查找
    $slug_val = $slug ? $this->generate_slug($slug) : $this->generate_slug($tag_name);
    if ($slug_val) {
      $term = term_exists($slug_val, 'post_tag');
      if ($term && !is_wp_error($term)) {
        return is_array($term) ? (int)$term['term_id'] : (int)$term;
      }
    }

    // 创建新标签
    $args = $slug_val ? ['slug' => $slug_val] : [];
    $new = wp_insert_term($tag_name, 'post_tag', $args);
    if (!is_wp_error($new) && isset($new['term_id'])) {
      if (WP_AI_DEBUG) {
        wp_ai_publish_log("[DEBUG][core] 创建新标签: {$tag_name} id={$new['term_id']}");
      }
      return (int)$new['term_id'];
    }

    wp_ai_publish_log('[ERROR][core] 创建标签失败: ' . $tag_name);
    return 0;
  }

  // -----------------------------------------------------------------------
  // 批量生成标题/摘要
  // -----------------------------------------------------------------------

  /**
   * 批量生成标题/摘要并保存到数据库（供定时任务调用）。
   *
   * @param  int   $count        需要生成的总数
   * @param  array $exclude_titles 需要排除的标题列表
   * @return int 成功保存的数量
   */
  public function generate_titles_batch(int $count, array $exclude_titles = []): int
  {
    $config = $this->config;
    $categories = $this->task_config['categories'] ?? [];

    if (empty($categories)) {
      wp_ai_publish_log("[ERROR][core] 任务({$this->task_id}) 无分类配置，无法自动生成");
      return 0;
    }

    $distribution = $this->distribute_count_by_category($count);
    $batch_size = max(1, intval($config['content']['batch_size'] ?? 5));
    $max_retry = max(0, intval($config['content']['max_retry_count'] ?? 3));

    $saved_total = 0;
    $existing_titles = array_unique(array_filter($exclude_titles, 'is_scalar'));

    foreach ($distribution as $cat_name => $target) {
      if ($target <= 0) continue;

      $cat_info = $categories[$cat_name] ?? [];
      $term = get_term_by('name', $cat_name, 'category');
      $cat_id = $term ? (int)$term->term_id : 0;
      $keywords = (array)($cat_info['keywords'] ?? []);
      $topic = implode(', ', $keywords);

      $generated = 0;
      $retry = 0;
      $excluded_titles = [];

      while ($generated < $target && $retry <= $max_retry) {
        $need = $target - $generated;
        $current_batch = min($need, $batch_size);

        $prompt = $this->build_prompt_batch($topic, $current_batch, $excluded_titles);
        $gen_temperature = floatval($config['content']['title_temperature'] ?? 0.8);
        $gen_max_tokens = intval($config['content']['title_max_tokens'] ?? 4000);
        $raw = $this->call_api($prompt, $gen_temperature, $gen_max_tokens);

        if (!$raw) {
          wp_ai_publish_log("[ERROR][core] 自动生成 API 调用失败: {$cat_name}");
          $retry++;
          sleep(1);
          continue;
        }

        $items = $this->extract_json_array($raw);
        if (empty($items)) {
          wp_ai_publish_log("[ERROR][core] 自动生成 JSON 解析失败: {$cat_name}");
          $retry++;
          sleep(1);
          continue;
        }

        $saved_batch = 0;
        $duplicates_in_batch = [];

        foreach ($items as $item) {
          if ($generated >= $target) break;

          $title = trim((string)($item['title'] ?? ''));
          if (!$title) continue;

          if (in_array($title, $existing_titles, true)) {
            $duplicates_in_batch[] = $title;
            continue;
          }

          $existing_titles[] = $title;
          $summary = trim((string)($item['summary'] ?? ''));
          $tags_json = !empty($item['tags']) ? wp_json_encode($item['tags']) : '';

          $insert_id = wp_ai_db_insert_generated([
            'task_id' => $this->task_id,
            'title' => $title,
            'summary' => $summary,
            'tags' => $tags_json,
            'category_name' => $cat_name,
            'category_id' => $cat_id,
          ]);

          if ($insert_id > 0) {
            $saved_batch++;
            $generated++;
            $saved_total++;
          }
        }

        if ($saved_batch > 0) {
          $retry = 0;
          wp_ai_publish_log("[DEBUG][core] 自动生成 {$cat_name} 本批保存 {$saved_batch} 条");
        } elseif (!empty($duplicates_in_batch)) {
          $retry++;
          $excluded_titles = array_unique(array_merge($excluded_titles, $duplicates_in_batch));
        } else {
          $retry++;
        }

        sleep(1);
      }
    }

    wp_ai_publish_log("[DEBUG][core] 自动生成完成，总计 {$saved_total} 条");
    return $saved_total;
  }

  // -----------------------------------------------------------------------
  // 发布调度
  // -----------------------------------------------------------------------

  /**
   * 生成下一次发布时间。
   * 支持 每日、每周、每月 模式。
   *
   * @param int $after_dt 参考时间戳
   * @return int
   */
  public function get_next_publish_time(int $after_dt): int
  {
    $settings = $this->task_config['publish_settings'] ?? [];
    $type     = $settings['schedule_type'] ?? 'daily';
    $single_time  = $settings['schedule_time'] ?? '10:00';
    $days         = $settings['schedule_days'] ?? [];

    $daily_times = $settings['daily_post_times'] ?? ['10:00'];
    if (is_string($daily_times)) {
      $daily_times = array_filter(array_map('trim', explode(',', $daily_times)));
    }
    if (empty($daily_times)) {
      $daily_times = ['10:00'];
    }

    // 使用 DateTime 进行基准转换
    $base_dt = new DateTime();
    $base_dt->setTimestamp($after_dt);

    if ($type === 'daily') {
      $candidates = [];
      foreach ($daily_times as $t) {
        $parts = explode(':', $t);
        if (count($parts) < 2) continue;
        $h = intval($parts[0]);
        $m = intval($parts[1]);

        $slot = clone $base_dt;
        $slot->setTime($h, $m, 0);
        if ($slot->getTimestamp() > $after_dt) {
          $candidates[] = $slot->getTimestamp();
        } else {
          $slot->modify('+1 day');
          $candidates[] = $slot->getTimestamp();
        }
      }
      if (!empty($candidates)) {
        sort($candidates);
        return $candidates[0];
      }
      return $after_dt + 3600;
    }

    if ($type === 'weekly') {
      if (empty($days)) {
        wp_ai_publish_log("[WARNING][core] 任务({$this->task_id}) 为每周发布但未选择日期。");
        return $after_dt + 86400;
      }

      $parts = explode(':', $single_time);
      $h = intval($parts[0] ?? 10);
      $m = intval($parts[1] ?? 0);

      $day_map = [
        'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday',
        'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'
      ];
      $candidates = [];

      foreach ($days as $short_day) {
        if (!isset($day_map[$short_day])) continue;
        $full_day = $day_map[$short_day];

        $next = clone $base_dt;
        $next->setTime($h, $m, 0);

        // 如果今天不是该周几，或者已经是该时间点之后，则找下一个该周几
        if (strtolower($next->format('D')) !== substr(strtolower($full_day), 0, 3) || $next->getTimestamp() <= $after_dt) {
          $next->modify("next $full_day");
          $next->setTime($h, $m, 0);
        }
        $candidates[] = $next->getTimestamp();
      }

      if (!empty($candidates)) {
        sort($candidates);
        return $candidates[0];
      }
      return $after_dt + 86400;
    }

    if ($type === 'monthly') {
      if (empty($days)) {
        wp_ai_publish_log("[WARNING][core] 任务({$this->task_id}) 为每月发布但未选择日期。");
        return $after_dt + 86400; // 兜底：24h后
      }

      $parts = explode(':', $single_time);
      $h = intval($parts[0] ?? 10);
      $m = intval($parts[1] ?? 0);

      $candidates = [];
      foreach ($days as $d_num) {
        $target_day = intval($d_num);
        if ($target_day < 1) continue;

        // 生成本月的候选槽（处理短月逻辑）
        $slot = clone $base_dt;
        $year = intval($slot->format('Y'));
        $month = intval($slot->format('m'));
        $days_in_month = (int) $slot->format('t');
        $actual_day = min($target_day, $days_in_month);

        $slot->setDate($year, $month, $actual_day);
        $slot->setTime($h, $m, 0);

        if ($slot->getTimestamp() > $after_dt) {
          $candidates[] = $slot->getTimestamp();
        } else {
          // 找下个月的该日期
          $slot->modify('first day of next month');
          $next_year = intval($slot->format('Y'));
          $next_month = intval($slot->format('m'));
          $days_in_next_month = (int) $slot->format('t');
          $actual_next_day = min($target_day, $days_in_next_month);
          $slot->setDate($next_year, $next_month, $actual_next_day);
          $slot->setTime($h, $m, 0);
          $candidates[] = $slot->getTimestamp();
        }
      }

      if (!empty($candidates)) {
        sort($candidates);
        return $candidates[0];
      }
      return $after_dt + 86400;
    }

    return $after_dt + 3600;
  }

  // -----------------------------------------------------------------------
  // 批量发布
  // -----------------------------------------------------------------------

  /**
   * 将传入的条目列表发布为 WordPress 文章（定时发布）。
   *
   * @param  array<int, array<string, mixed>> $entries 条目数组
   * @param  int $limit 一次最多发布的条目数
   * @return array{count: int, is_done: bool} 成功发布数量和是否全部完成
   */
  public function publish_entries(array $entries, int $limit = 0): array
  {
    $unpublished = array_values(
      array_filter($entries, fn(array $entry): bool => empty($entry['published']))
    );

    $status = wp_ai_get_task_status('publish', $this->task_id);
    $current_done = intval($status['done'] ?? 0);
    $is_running = !empty($status['running']);

    if (!$is_running || $current_done === 0) {
      $current_total = count($unpublished);
      $current_done = 0;
    } else {
      $current_total = $current_done + count($unpublished);
    }

    if (empty($unpublished)) {
      wp_ai_set_task_status('publish', [
        'running' => false,
        'stopped' => false,
        'total' => $current_total,
        'done' => $current_done,
        'message' => __('没有未发布的文章。', 'wp-ai-publish'),
      ], $this->task_id);
      return ['count' => 0, 'is_done' => true];
    }

    wp_ai_set_task_status('publish', [
      'running' => true,
      'stopped' => false,
      'total' => $current_total,
      'done' => $current_done,
      'message' => __('发布已开始。', 'wp-ai-publish'),
    ], $this->task_id);
    wp_ai_publish_log('[DEBUG][core] 开始发布，待处理总条目: ' . count($unpublished));

    $image_ids = $this->resolve_image_ids(
      $this->task_config['publish_settings']['featured_image_ids'] ?? []
    );

    $count = 0;
    $time_key = 'wp_ai_publish_task_last_time_' . sanitize_key($this->task_id);
    $stored = (int) get_option($time_key, 0);
    $last_time = ($stored > time()) ? $stored : time();

    foreach ($unpublished as $entry) {
      if ($limit > 0 && $count >= $limit) {
        wp_ai_publish_log('[DEBUG][core] 达到本批次上限: ' . $limit);
        break;
      }

      if (!empty(wp_ai_get_task_status('publish', $this->task_id)['stopped'])) {
        wp_ai_publish_log('[DEBUG][core] 发布任务已停止');
        wp_ai_set_task_status('publish', [
          'running' => false,
          'message' => __('发布任务已被用户停止。', 'wp-ai-publish'),
        ], $this->task_id);
        return ['count' => $count, 'is_done' => true];
      }

      $publish_dt = $this->get_next_publish_time($last_time);
      $last_time = $publish_dt;

      $title = (string) $entry['title'];
      $summary = (string) $entry['summary'];
      $catname = (string) $entry['category_name'];
      $catid = intval($entry['category_id']);
      $entry_id = intval($entry['id']);

      // 发布时检查分类是否仍然有效
      if ($catid > 0) {
        $publish_term = term_exists((int) $catid, 'category');
        if (!$publish_term) {
          wp_ai_publish_log(
            "[WARNING] 任务 \"{$this->task_id}\" 条目 #{$entry_id} 的分类 \"{$catname}\"（ID: {$catid}）"
              . '在 WordPress 中已不存在，发布后将使用系统默认分类。'
          );
        }
      } elseif ($catname !== '') {
        wp_ai_publish_log(
          "[WARNING] 任务 \"{$this->task_id}\" 条目 #{$entry_id} 的分类 \"{$catname}\" 缺少有效的分类 ID，"
            . '发布后将使用系统默认分类。'
        );
      }

      $article = $this->generate_article_content($title, $summary, $catname);

      if ($article === false) {
        wp_ai_publish_log('[ERROR][core] 文章生成失败，跳过发布: "' . $title . '"');

        if (!empty($this->config['content']['auto_generate_tags'])) {
          $fallback_tags = $this->generate_tags_for_title($title, $summary);
          if (!empty($fallback_tags)) {
            wp_ai_publish_log('[DEBUG][core] 降级标签: ' . json_encode($fallback_tags));
            wp_ai_db_update_tags($entry_id, wp_json_encode($fallback_tags));
          }
        }

        wp_ai_set_task_status('publish', [
          'running' => true,
          'total' => $current_total,
          'done' => $current_done + $count + 1,
          'message' => __('发布进行中。', 'wp-ai-publish'),
        ], $this->task_id);
        continue;
      }

      $all_tags = $this->parse_entry_tags($entry, $article['tags']);
      wp_ai_publish_log('[DEBUG][core] 文章标签: "' . $title . '": ' . json_encode($all_tags));

      $tag_ids = [];
      if (!empty($this->config['content']['auto_generate_tags'])) {
        foreach ($all_tags as $tag_info) {
          if (is_array($tag_info) && !empty($tag_info['name'])) {
            $tag_id = $this->get_or_create_tag(
              $tag_info['name'],
              $tag_info['slug'] ?? ''
            );
            if ($tag_id > 0) {
              $tag_ids[] = $tag_id;
            }
          }
        }
      }

      if (!empty($image_ids)) {
        $img_count = count($image_ids);
        $ptr_key = 'wp_ai_publish_task_img_ptr_' . sanitize_key($this->task_id);
        $ptr = (int) get_option($ptr_key, 0);
        $feat_id = (int) $image_ids[$ptr % $img_count];
        update_option($ptr_key, ($ptr + 1) % $img_count);
      } else {
        $feat_id = 0;
      }

      // 将特色图片插入文章正文
      $content = $article['content'];
      $ps = $this->task_config['publish_settings'];
      if (!empty($ps['insert_featured_image']) && !empty($feat_id)) {
        $img_src = wp_get_attachment_image_src($feat_id, 'full');
        if ($img_src) {
          $alt_text = get_post_meta($feat_id, '_wp_attachment_image_alt', true);
          if (empty($alt_text)) {
            $alt_text = $title;
          }
          $img_tag = '<p style="text-align:center;"><img src="' . esc_url($img_src[0]) . '" alt="' . esc_attr($alt_text) . '" class="wp-ai-featured-image" /></p>';

          if (!empty($ps['featured_image_position']) && $ps['featured_image_position'] === 'after_first_p') {
            $inserted = false;
            // 找第一个非空 <p>
            if (preg_match('/<p(?:[^>]*)>(?!\s*<\/p>)/i', $content, $p_match, PREG_OFFSET_CAPTURE)) {
              $close_pos = strpos($content, '</p>', $p_match[0][1] + strlen($p_match[0][0]));
              if ($close_pos !== false) {
                $insert_pos = $close_pos + 4;
                $content = substr($content, 0, $insert_pos) . "\n" . $img_tag . "\n" . substr($content, $insert_pos);
                $inserted = true;
              }
            }
            // 兜底：第一个非空 <div>
            if (!$inserted && preg_match('/<div(?:[^>]*)>(?!\s*<\/div>)/i', $content, $d_match, PREG_OFFSET_CAPTURE)) {
              $close_pos = strpos($content, '</div>', $d_match[0][1] + strlen($d_match[0][0]));
              if ($close_pos !== false) {
                $insert_pos = $close_pos + 6;
                $content = substr($content, 0, $insert_pos) . "\n" . $img_tag . "\n" . substr($content, $insert_pos);
                $inserted = true;
              }
            }
            // 最终兜底：文章顶部
            if (!$inserted) {
              $content = $img_tag . "\n" . $content;
            }
          } else {
            $content = $img_tag . "\n" . $content;
          }
        }
      }

      $postarr = [
        'post_title' => $title,
        'post_content' => $content,
        'post_excerpt' => $summary,
        'post_status' => 'future',
        'post_date' => date('Y-m-d H:i:s', $publish_dt),
        'post_category' => $catid ? [$catid] : [],
        'post_name' => $article['slug'],
      ];

      $post_id = wp_insert_post($postarr);

      if ($post_id && !is_wp_error($post_id)) {
        update_option($time_key, $publish_dt);

        if ($feat_id) {
          $res = set_post_thumbnail($post_id, $feat_id);
          if (!$res) {
            wp_ai_publish_log("[ERROR][core] 设置特色图片 {$feat_id} 到文章 {$post_id} 失败");
          }
        }

        if (!empty($tag_ids)) {
          wp_set_object_terms($post_id, $tag_ids, 'post_tag');
        }

        $permalink = get_permalink($post_id);
        wp_ai_publish_log('[DEBUG][core] 发布成功: "' . $title . '" → ' . $permalink);

        wp_ai_db_mark_published($entry_id, [
          'published_time' => date('Y-m-d H:i:s', $publish_dt),
          'article_generated_at' => current_time('mysql'),
          'post_url' => $permalink,
        ]);
        $count++;
      } else {
        wp_ai_publish_log('[ERROR][core] wp_insert_post 失败: "' . $title . '"');
      }

      wp_ai_set_task_status('publish', [
        'running' => true,
        'total' => $current_total,
        'done' => $current_done + $count,
        'message' => __('发布进行中。', 'wp-ai-publish'),
      ], $this->task_id);
    }

    $remaining = count($unpublished) - $count;
    $is_done = false;

    if ($remaining <= 0) {
      $is_done = true;
      wp_ai_set_task_status('publish', [
        'running' => false,
        'stopped' => false,
        'total' => $current_total,
        'done' => $current_total,
        'message' => __('发布完成。', 'wp-ai-publish'),
      ], $this->task_id);
    } else {
      wp_ai_set_task_status('publish', [
        'running' => true,
        'stopped' => false,
        'total' => $current_total,
        'done' => $current_done + $count,
        'message' => __('批次发布完成，等待下一批次。', 'wp-ai-publish'),
      ], $this->task_id);
    }

    return ['count' => $count, 'is_done' => $is_done];
  }

  // -----------------------------------------------------------------------
  // 私有辅助
  // -----------------------------------------------------------------------

  /**
   * 根据标题/摘要生成备用标签（文章生成失败时的降级处理）。
   *
   * @param  string $title   文章标题
   * @param  string $summary 文章摘要
   * @return array<int, array<string, string>>
   */
  private function generate_tags_for_title(string $title, string $summary): array
  {
    if (empty($this->config['api']['api_key'])) {
      return [];
    }

    $prompt = "根据以下标题和摘要生成最多5个中文标签，输出 JSON 数组，"
      . "每个标签包含\"name\"和\"slug\"字段。slug 必须是英文小写、连字符分隔。"
      . "不要多余说明。\n\n标题：" . $title . "\n摘要：" . $summary;

    $resp = $this->call_api($prompt, 0.5, 200);
    if (!$resp) {
      return [];
    }

    $decoded = json_decode($resp, true);
    if (is_array($decoded)) {
      return $this->normalize_tags_array($decoded);
    }

    return [];
  }

  /**
   * 将 tags 数组统一规范化为 [{name, slug}, ...] 格式。
   *
   * @param  mixed $tags 原始 tags（可能是字符串数组或对象数组）
   * @return array<int, array<string, string>>
   */
  private function normalize_tags_array(mixed $tags): array
  {
    if (!is_array($tags)) {
      return [];
    }

    $result = [];
    foreach ($tags as &$tg) {
      if (is_string($tg)) {
        $tg = ['name' => $tg, 'slug' => ''];
      }
      if (is_array($tg)) {
        if (empty($tg['slug'])) {
          $tg['slug'] = $this->generate_slug($tg['name'] ?? '');
        } else {
          $tg['slug'] = $this->generate_slug($tg['slug']);
        }
        $result[] = $tg;
      }
    }
    unset($tg);

    return $result;
  }

  /**
   * 从条目字段中解析标签（优先使用手动标签，其次 AI 生成）。
   *
   * @param  array<string, mixed>            $entry    数据库条目
   * @param  array<int, array<string, string>> $ai_tags  AI 文章生成结果中的 tags
   * @return array<int, array<string, string>>
   */
  private function parse_entry_tags(array $entry, array $ai_tags): array
  {
    $all_tags = [];

    if (!empty($entry['tags'])) {
      $raw_tags = (string)$entry['tags'];
      if (str_starts_with(trim($raw_tags), '[')) {
        $decoded = json_decode($raw_tags, true);
        if (is_array($decoded)) {
          foreach ($decoded as $t) {
            if (is_array($t) && !empty($t['name'])) {
              $all_tags[] = $t;
            } elseif (is_string($t)) {
              $all_tags[] = ['name' => $t, 'slug' => ''];
            }
          }
        }
      } else {
        foreach (array_filter(array_map('trim', explode(',', $raw_tags))) as $p) {
          $all_tags[] = ['name' => $p, 'slug' => ''];
        }
      }
    }

    if (empty($all_tags)) {
      $all_tags = $ai_tags;
    }

    return $all_tags;
  }

  /**
   * 将 featured_image_ids 配置值统一转为 int[]。
   *
   * @param  mixed $image_ids
   * @return int[]
   */
  private function resolve_image_ids(mixed $image_ids): array
  {
    if (!is_array($image_ids)) {
      if (is_string($image_ids)) {
        $image_ids = array_values(array_filter(
          array_map('intval', explode(',', $image_ids)),
          fn(int $id): bool => $id > 0
        ));
      } else {
        $image_ids = [];
      }
    }
    return $image_ids;
  }
}
