# 技术架构

> 更新时间：2026-12-26

## 系统概览

WordPress AI Publish 是单插件架构：WordPress 后台负责配置与操作，PHP 模块处理生成、发布、GEO 与升级逻辑，WordPress 数据库保存配置、任务状态、日志和生成条目，外部 AI 服务提供文本生成与检测能力。

```mermaid
flowchart LR
    Admin["WordPress 后台"] --> AJAX["AJAX 路由"]
    Cron["WP-Cron 定时任务"] --> Core["AI 发布核心"]
    AJAX --> Core
    Core --> AI["OpenAI 兼容 AI 接口"]
    Core --> Entries[("ai_publish_entries")]
    Core --> Posts["WordPress 文章"]
    Gutenberg["Gutenberg GEO 侧边栏"] --> GeoAjax["GEO AJAX 路由"]
    GeoAjax --> Geo["GEO 改写与检测引擎"]
    Geo --> AI
    Geo --> Posts
    Updater["在线升级客户端"] --> UpdateServer["更新服务 JSON"]
```

## 模块与职责

| 模块 | 职责 |
| --- | --- |
| `wordpress-ai-publish.php` | 常量定义、模块加载顺序、激活/停用钩子、Cron 调度与自动任务入口、数据库版本检查 |
| `includes/config.php` | 默认配置、语言列表、配置深度合并、清理与 `pre_update_option` 写入保护 |
| `includes/task-status.php` | 运行日志和任务状态选项的读写、重置与兼容旧状态键 |
| `includes/db-entries.php` | 创建 `{prefix}ai_publish_entries` 表，提供分页查询、保存、发布标记、更新标签与删除 |
| `includes/class-ai-publisher-core.php` | 调用 AI API，生成标题/摘要/正文，分配分类、标签、特色图片，发布文章 |
| `includes/ajax-handlers.php` | 后台管理 AJAX：生成、保存、删除、发布、日志、状态与停止控制 |
| `includes/class-geo-rewrite.php` | 构建 GEO 改写/检测 Prompt，调用 AI，解析 JSON，返回分数或改写结果 |
| `includes/geo-ajax-handlers.php` | GEO 改写、检测、模板列表 AJAX 路由 |
| `includes/admin-menu.php` | 后台菜单、Settings API、页面渲染、后台资源和 Gutenberg 侧边栏资源入队 |
| `includes/auto-updater.php` | 通用 WordPress 在线升级客户端，读取 `Update URI` 并缓存远程版本信息 |
| `admin.js` / `admin.css` | 后台任务生成、发布与结果页交互和样式 |
| `assets/geo-sidebar.js` / `assets/geo-sidebar.css` | Gutenberg 侧边栏 UI、评分展示与 GEO 操作 |
| `README.txt` / `GEO-PROMPT-IMPROVEMENTS.md` | WordPress 发布元数据/更新日志与 GEO Prompt 设计记录 |

## 数据流

### 1. 批量生成与发布

1. 管理员在后台或 WP-Cron 触发任务；配置从 `wp_ai_publish_config` 读取并按默认值合并。
2. `WP_AI_Publisher_Core` 按任务分类与数量生成标题/摘要，去重后写入 `{prefix}ai_publish_entries`。
3. 正文阶段读取未发布条目，调用 AI 生成正文与标签，解析 JSON 并创建 WordPress 文章。
4. 发布结果回写条目的已发布状态、发布时间与文章 URL，并更新任务状态和日志。

### 2. GEO 改写与检测

1. 文章编辑器的 Gutenberg 侧边栏通过管理员 AJAX 发送文章 ID、模板、补充要求和目标语言。
2. `WP_AI_GEO_Rewrite` 读取文章与模板配置，构建 Prompt 并调用 AI。
3. 改写结果解析为标题、标签和 HTML 正文后返回编辑器；检测结果解析为总分、等级、维度和建议。
4. 任何解析或接口异常都返回错误，不覆盖原文章。

### 3. 在线升级

1. 插件入口加载 `includes/auto-updater.php`。
2. 升级客户端读取插件头部 `Update URI` 和当前版本。
3. 客户端请求远程 JSON，使用一天的 transient 缓存，并向 WordPress 更新界面注入可用更新。

## 数据模型

### WordPress 选项

| 选项 | 用途 |
| --- | --- |
| `wp_ai_publish_config` | 插件全局配置、API 配置、模板和任务定义 |
| `wp_ai_publish_log` | 后台可查看的运行日志 |
| `wp_ai_publish_db_version` | 自定义表结构版本，当前代码使用 `1.2` |
| 任务状态选项 | 通过 `wp_ai_get_task_status_option_key()` 按任务和阶段保存进度 |
| 发布辅助选项 | 保存发布时段已处理标记、特色图片轮转索引与上次发布时间 |

### 自定义表 `{prefix}ai_publish_entries`

主要字段：`id`、`title`、`summary`、`category_id`、`category_name`、`tags`、`created_at`、`article_generated_at`、`published`、`published_time`、`post_url`、`task_id`。

## 接口与钩子

### 后台页面

`wp-ai-publish`（任务管理）、`wp-ai-publish-results`（生成结果）、`wp-ai-publish-api`（API 配置）、`wp-ai-publish-prompt`（指令模板）、`wp-ai-publish-log`（运行日志）、`wp-ai-publish-tutorial`（使用教程）。

### AJAX Action

- 后台管理：`wp_ai_generate`、`wp_ai_save_entry`、`wp_ai_delete_entry`、`wp_ai_bulk_delete_entries`、`wp_ai_publish_entries`、`wp_ai_get_entries`、`wp_ai_get_log`、`wp_ai_toggle_log`、`wp_ai_clear_log`、`wp_ai_get_generate_status`、`wp_ai_stop_generate`、`wp_ai_get_publish_status`、`wp_ai_stop_publish`、`wp_ai_delete_prompt_template`、`wp_ai_delete_task`、`wp_ai_toggle_task_pause`。
- GEO：`wp_ai_geo_rewrite`、`wp_ai_geo_inspect`、`wp_ai_geo_get_templates`。

### 主要 WordPress 钩子

`admin_menu`、`admin_init`、`admin_enqueue_scripts`、`enqueue_block_editor_assets`、`wp_ajax_*`、`wp_ai_cron_hook`、`cron_schedules`、激活/停用钩子，以及升级客户端的 `pre_set_site_transient_update_plugins`、`plugins_api` 等过滤器。

## 部署与运行

- 作为 WordPress 插件放入 `wp-content/plugins/wordpress-ai-publish/`，无需构建步骤。
- 激活时创建/升级自定义表，初始化默认配置并安排每分钟运行的 WP-Cron 钩子。
- 停用时清理 `wp_ai_cron_hook` 定时任务。
- 在线更新地址来自插件头部 `Update URI`：`https://update.xu-long.com/plugins/wordpress-ai-publish.json`。

## 安全边界

- WordPress 管理员是唯一可信角色；管理操作必须同时验证登录权限与 Nonce。
- 外部输入、AI 返回文本和远程更新 JSON 均不可信；输出需按上下文清理/转义。
- API Key 仅保存在 WordPress 数据库配置中，不进入代码、日志、前端或 Git。
- 当前没有独立的全局限流和自动化安全测试模块，详见 [SECURITY.md](../SECURITY.md)。

## 已知限制

- 无自动化测试套件；真实 AI API、Cron 与 Gutenberg 功能需在 WordPress 测试站点验证。
- 依赖外部 AI 接口和自托管更新服务，外部服务的可用性与配置由站点管理员负责。
- 当前插件头 `Tested up to: 6.7` 与 `README.txt` / 更新 JSON 的 `6.9.5` 不一致，发布前需确认统一。
