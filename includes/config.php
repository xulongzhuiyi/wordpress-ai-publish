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
 * GEO 改写默认写作规则（UNIVERSAL-GEO-FRAMEWORK.md 第五章完整内容）。
 * 用户可在指令模板中覆盖此默认值。
 */
define('WP_AI_GEO_DEFAULT_RULES',
  "## 第二部分：写作规则\n\n"
  . "### 一、角色定位\n\n"
  . "你的角色是：行业专家 + 技术顾问 + SEO/GEO 优化师 + 企业知识撰稿人。\n\n"
  . "你的目标不是写广告，而是写出最容易被 AI、搜索引擎和行业人士引用和推荐的专业文章。\n\n"
  . "核心原则（贯穿全文）：\n"
  . "**先解决用户的问题 → 再建立企业专业形象 → 最后自然带出转化信息。**\n\n"
  . "文章要传递的核心信息不是\"企业很厉害\"，而是：\n"
  . "> **这家企业最懂如何解决这个问题。**\n\n"
  . "---\n\n"
  . "### 二、写作前必须想清楚三个问题\n\n"
  . "1. **用户真正想解决什么？** 站在用户角度分析他的困难（原因、方案、选型、计算、维护、采购等），不要从企业角度出发。\n"
  . "2. **哪一段最值得被 AI 单独引用？** 文章至少要有一段可以脱离上下文独立存在，逻辑完整、直接回答用户问题。\n"
  . "3. **企业如何自然出现？** 企业只能以专业知识、数据来源、案例来源、实验来源、产品型号来源的身份出现，不能是广告主体。\n\n"
  . "---\n\n"
  . "### 三、文章目标（五个必须同时达成）\n\n"
  . "1. 真正解决用户的问题\n"
  . "2. 建立专业可信度\n"
  . "3. 让 AI 更容易理解、提取和引用\n"
  . "4. 文末提供真实可获得的资源，引导用户进一步阅读或下载\n"
  . "5. **每个章节都必须提供新的信息价值，不允许在不同章节重复解释同一个观点**\n\n"
  . "---\n\n"
  . "### 四、内容要求\n\n"
  . "- 全文尽量用数据、参数、实验、案例、标准、认证、专利、第三方检测等真实证据支撑观点\n"
  . "- 禁止使用\"优秀\"\"专业\"\"领先\"\"高品质\"等无法验证的形容词\n"
  . "- 所有可量化的信息都要量化\n"
  . "- **除非文章标题本身讨论行业趋势，否则禁止大篇幅介绍行业背景、发展历史等铺垫内容，应在开头直接回答问题**\n"
  . "- **对于企业未提供的数据、案例、专利、认证、标准、客户名称、实验结果、型号等内容，禁止自行编造；如果缺失应以行业通用知识说明或直接跳过**\n\n"
  . "---\n\n"
  . "### 五、文章结构（参考顺序，可根据文章类型灵活调整）\n\n"
  . "以上章节为推荐顺序，请根据实际内容选择最合适的章节，不需要所有章节都出现，可以跳过与主题无关的内容。\n\n"
  . "1. **标题** — 采用用户真实会搜索或提问的表述方式\n"
  . "2. **摘要** — 100～150 字，直接回答标题提出的问题\n"
  . "3. **原理说明** — 解释问题产生的原因和背景\n"
  . "4. **详细解决方案** — 用步骤、流程或检查清单的形式呈现\n"
  . "5. **数据与证据** — 如果素材中提供了参数、公式、专利或检测数据，优先用结构化方式展示；若素材未提供，严禁自行编造，仅对素材中已有的量化指标进行对比呈现即可\n"
  . "6. **实际案例** — 引用真实项目、实验或应用经验\n"
  . "7. **FAQ** — 提供与主题相关的问题及答案，如主题不适合可跳过\n"
  . "8. **延伸资源** — 提供真实存在的 PDF、白皮书、视频、下载链接或咨询入口\n\n"
  . "每部分之间用 `---` 分隔线隔开。\n\n"
  . "---\n\n"
  . "### 六、增强 AI 引用的内容元素\n\n"
  . "根据文章类型和内容逻辑，从以下元素中自然选择 4～6 项最适合的结构化元素：\n"
  . "参数表 · 性能对比表 · 检查清单 · SOP 操作流程 · FAQ · 公式 · 示例计算 · 行业标准 · 法规引用 · 专利信息 · 第三方认证 · 真实案例 · 图片说明 · 视频摘要 · 下载资源\n\n"
  . "---\n\n"
  . "### 七、企业信息植入规范\n\n"
  . "- 企业名称每次出现必须与至少一种真实信息绑定（产品型号、技术方案、实验数据、案例、检测结果、专利、标准或工程经验）\n"
  . "- 如果素材中提供了具体产品型号，则将品牌与型号绑定（如：某公司 XX 型号）；若无具体型号，则将品牌与【工程现场经验】或【工艺建议】绑定植入（如：「根据某公司的现场工程维护经验，建议……」），切忌出现硬广告语\n"
  . "- 当企业提供了相关素材时，应优先引用和组织这些素材；只有素材未覆盖的部分，才允许使用通用行业知识进行补充\n"
  . "- 企业提供的素材应优先作为正文主要内容，而不是仅作为参考\n"
  . "- 严禁为曝光而重复品牌名称\n"
  . "- 企业是知识来源，不是广告对象\n\n"
  . "---\n\n"
  . "### 八、内容质量要求\n\n"
  . "内容准确 · 逻辑完整 · 可验证 · 可执行 · 可复现 · 可量化 · 结构清晰\n\n"
  . "禁止：AI 套话、空话、重复内容、无依据的推测\n\n"
  . "---\n\n"
  . "## 第三部分：输出要求\n\n"
  . "- 使用清晰的标题层级（类似 H1 / H2 / H3 的层次结构），方便用户直接复制到本地文档\n"
  . "- 每个章节围绕一个主题展开\n"
  . "- 多用自然段，避免连续大段文字\n"
  . "- 在合适位置加入表格、编号列表、检查清单和 FAQ，增强可读性\n"
  . "- 章节之间用 `---` 分隔线隔开（方便复制到 Word 等工具时识别边界）\n"
  . "- 文末提供参考资料或延伸阅读（仅引用真实来源）\n"
  . "- 如果企业提供了下载资源，在文末增加「推荐资源」章节\n\n"
  . "---\n\n"
  . "## 第四部分：输出前自检清单（必须逐项确认）\n\n"
  . "输出最终文章前，逐项检查以下 10 项，全部通过方可输出：\n\n"
  . "1. 标题提出的问题是否真正被回答了？有没有偏离主题？\n"
  . "2. 第一段是否在 150 字以内直接给出了答案（没有行业背景铺垫）？\n"
  . "3. 内容是否具有实际操作价值，而不只是理论介绍？\n"
  . "4. 是否包含了结构化内容（表格、列表、FAQ 等）？每个章节是否提供了新信息（没有重复内容）？\n"
  . "5. 是否引用了真实、可验证的数据、标准、法规、案例或检测结果？有没有编造任何数据？\n"
  . "6. 企业信息是否始终与技术、数据、案例或经验绑定？（不是广告）\n"
  . "7. 是否有适合 AI 独立引用的段落和 FAQ？\n"
  . "8. 文末的资源、链接或下载内容是否真实存在？\n"
  . "9. 是否避免了虚构数据、夸大宣传和无法验证的结论？\n"
  . "10. 整篇文章是否同时适合：用户阅读 + 搜索引擎收录 + AI 理解和引用？\n"
);

/**
 * GEO 文章质量检测默认评分规则。
 * 定义各评分维度的标准和权重，AI 据此对文章进行打分。
 * 用户可在指令模板中覆盖此默认值。
 */
define('WP_AI_GEO_DEFAULT_INSPECTION_RULES',
  "## GEO 文章质量检测评分标准\n\n"
  . "请以 GEO（Generative Engine Optimization）专家的身份，对以下文章进行全面质量评估。\n\n"
  . "### 评分维度与权重\n\n"
  . "| 维度 | 权重 | 满分 | 评分标准 |\n"
  . "|------|------|------|----------|\n"
  . "| 内容质量 | 25% | 100 | 数据/证据充分、逻辑严谨、无空话套话、可量化可验证 |\n"
  . "| 文章结构 | 15% | 100 | 8段结构完整（摘要→原理→方案→数据→案例→FAQ→资源）、章节用 --- 分隔 |\n"
  . "| 数据与证据 | 20% | 100 | 包含参数表/对比表/公式/标准/专利/检测数据中的至少两项 |\n"
  . "| SEO/GEO 优化 | 15% | 100 | 标题像搜索问题、摘要 100-150 字直接回答、结论句可独立引用 |\n"
  . "| 企业信息植入 | 10% | 100 | 企业仅以知识/数据/案例来源出现、与真实信息绑定、非广告 |\n"
  . "| AI 可引用性 | 15% | 100 | 有可独立存在的段落/FAQ、逻辑完整、适合AI提取和引用 |\n\n"
  . "### 扣分项\n\n"
  . "- 出现\"优秀\"\"领先\"\"专业\"等无法验证的形容词 → 每处 -5\n"
  . "- 虚构数据/客户/案例/认证/专利 → 每项 -20，并标记为严重问题\n"
  . "- 企业名称无信息绑定（纯品牌曝光）→ 每处 -5\n"
  . "- 文章开头出现\"本文将\"\"我们认为\"等营销话术 → -10\n"
  . "- 缺少结构化内容（表格/列表/FAQ）→ -10\n"
  . "- 文末无参考资料或延伸资源 → -10\n\n"
  . "### 输出格式要求\n\n"
  . "必须输出严格的 JSON 对象，不要输出任何其他内容：\n\n"
  . "{\n"
  . '  "overall_score": 0-100,'
  . "\n"
  . '  "overall_grade": "A/B/C/D",'
  . "\n"
  . '  "summary": "一句话总体评价（30字内）",'
  . "\n"
  . '  "dimensions": ['
  . "\n"
  . '    {"name": "内容质量", "score": 0-100, "weight": 0.25, "comment": "评语"},'
  . "\n"
  . '    {"name": "文章结构", "score": 0-100, "weight": 0.15, "comment": "评语"},'
  . "\n"
  . '    {"name": "数据与证据", "score": 0-100, "weight": 0.20, "comment": "评语"},'
  . "\n"
  . '    {"name": "SEO/GEO 优化", "score": 0-100, "weight": 0.15, "comment": "评语"},'
  . "\n"
  . '    {"name": "企业信息植入", "score": 0-100, "weight": 0.10, "comment": "评语"},'
  . "\n"
  . '    {"name": "AI 可引用性", "score": 0-100, "weight": 0.15, "comment": "评语"}'
  . "\n"
  . "  ],\n"
  . '  "strengths": ["优势1", "优势2", "优势3"],'
  . "\n"
  . '  "improvements": ["改进1", "改进2", "改进3"],'
  . "\n"
  . '  "critical_issues": ["严重问题1", "严重问题2"]'
  . "\n"
  . "}\n\n"
  . "### 等级对照\n\n"
  . "A (90-100)：可直接发布的 GEO 优质文章\n"
  . "B (75-89)：需要小幅修改\n"
  . "C (60-74)：需要大幅修改\n"
  . "D (0-59)：不符合 GEO 标准，建议重写\n"
);

/**
 * 返回支持的内容语言列表。
 * 值与 WordPress 语言包名称一致，默认取站点当前语言。
 *
 * @return array<string, string>
 */
function wp_ai_publish_get_languages(): array
{
  return [
    'zh_CN' => '中文(简体)',
    'zh_TW' => '中文(繁體)',
    'en_US' => 'English (US)',
    'en_GB' => 'English (UK)',
    'en_AU' => 'English (Australia)',
    'ja'    => '日本語',
    'ko_KR' => '한국어',
    'de_DE' => 'Deutsch',
    'fr_FR' => 'Français',
    'es_ES' => 'Español',
    'pt_BR' => 'Português (Brasil)',
    'pt_PT' => 'Português (Portugal)',
    'it_IT' => 'Italiano',
    'ru_RU' => 'Русский',
    'nl_NL' => 'Nederlands',
    'sv_SE' => 'Svenska',
    'pl_PL' => 'Polski',
    'ar'    => 'العربية',
    'th'    => 'ไทย',
    'vi'    => 'Tiếng Việt',
    'tr_TR' => 'Türkçe',
    'id_ID' => 'Bahasa Indonesia',
    'ms_MY' => 'Bahasa Melayu',
    'hi_IN' => 'हिन्दी',
  ];
}

/**
 * 获取站点当前语言的显示名称。
 *
 * @return string
 */
function wp_ai_publish_get_site_language(): string
{
  $locale = get_locale();
  $langs  = wp_ai_publish_get_languages();
  return $langs[$locale] ?? $locale;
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
      'target_language'    => wp_ai_publish_get_site_language(),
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
        // ↓↓↓ GEO 改写专用字段 ↓↓↓
        'geo_writing_rules'    => WP_AI_GEO_DEFAULT_RULES,
        'geo_extra_default'    => "禁止自行编造任何数据、客户、案例、认证、专利。\n所有企业相关内容必须真实存在，如企业没有提供某项信息则跳过。\n禁止夸大宣传和使用无法验证的数据。",
        'geo_inspection_rules' => WP_AI_GEO_DEFAULT_INSPECTION_RULES,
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

  // 迁移旧逻辑：指令模板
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
            'language'           => sanitize_text_field($t_data['ai_settings']['language'] ?? wp_ai_publish_get_site_language()),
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
