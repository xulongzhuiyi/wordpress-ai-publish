# WordPress AI Publish

## 项目是什么

WordPress AI Publish 是一个 WordPress 插件，用于调用 OpenAI 兼容接口（默认配置为 DeepSeek）批量生成文章标题、摘要和正文，支持多任务计划发布，并在 Gutenberg 编辑器中提供 GEO 文章改写与质量检测。

- 解决什么问题：减少选题、写作、配图、分类、标签和定时发布中的重复操作。
- 使用对象：拥有 WordPress 管理员权限的站点运营与内容维护人员。
- 版本：当前稳定版为 `3.8.1`。
- 许可证：[The Unlicense](LICENSE)，公有领域奉献，不限制使用、修改、商用和再分发。

## 功能

- AI 生成文章标题、摘要和正文。
- 多任务管理：任务级配置、分类分配、生成数量、生效时间、每日发布时间、暂停与恢复。
- 自动发布：通过 WP-Cron 定时生成并发布文章，支持分类、标签、特色图片和发布间隔控制。
- GEO 文章改写：在 Gutenberg 侧边栏选择指令模板、补充要求和目标语言，生成标题、标签与正文并回填编辑结果。
- GEO 文章质量检测：从内容、结构、数据、SEO、AI 可引用性等维度评分并给出改进建议。
- 多指令模板：配置站点信息、标题与摘要要求、GEO 写作规则、检测规则。
- 运行日志：按 GEO、核心、定时、配置、界面等模块筛选，支持日志开关与清理。
- 在线升级客户端：读取插件头部 `Update URI`，从自托管更新服务检查版本并显示更新信息。

## 环境要求

- WordPress：6.0 或更高版本。
- PHP：7.4 或更高版本。
- 数据库：WordPress 使用的 MySQL / MariaDB。
- 权限：WordPress 管理员（`manage_options`）用于配置、生成、发布和 GEO 操作。
- 外部服务：可访问所配置的 AI API 地址；检查在线更新时需能访问更新服务地址。
- 浏览器：支持 Gutenberg 区块编辑器的现代浏览器。

> 版本兼容上限以发布元数据为准。当前插件头、`README.txt` 与更新服务 JSON 中的兼容性字段存在差异，见 [docs/PITFALLS.md](docs/PITFALLS.md)。

## 安装

1. 将整个插件目录放入 WordPress 的 `wp-content/plugins/`，目录名保持为 `wordpress-ai-publish`。
2. 在 WordPress 后台“插件”页面启用 **WordPress AI Publish**。
3. 启用后插件会创建自定义数据表 `{prefix}ai_publish_entries` 并初始化默认配置。
4. 进入后台菜单“AI 发布”，先完成 API 配置和指令模板配置。

本插件没有 Composer、npm 或其他构建步骤，PHP、JavaScript 和 CSS 文件可直接运行。

## 配置

插件配置通过 WordPress 后台保存到数据库选项 `wp_ai_publish_config`，**不使用 `.env` 文件**。API Key 等敏感信息不得写入代码、README、日志或 Git 提交。

| 配置项 | 后台位置 | 说明 |
| --- | --- | --- |
| API Key / Base URL / Model | AI 发布 → API 配置 | AI 接口地址、密钥和模型；密钥仅保存在站点数据库配置中 |
| 任务配置 | AI 发布 → 任务管理 | 任务名称、指令模板、分类、生成数量、每日发布时间、生效时间、暂停状态等 |
| 指令模板 | AI 发布 → 指令模板 | 站点介绍、内容目的、标题/摘要要求、GEO 写作规则与检测规则 |
| 图片与发布参数 | 任务管理 | 特色图片日期范围、每日发布时间、文章生成参数等 |
| 运行日志 | AI 发布 → 运行日志 | 查看、筛选、开关和清理日志 |

`WP_AI_DEBUG` 可在站点配置中提前定义；未定义时由后台日志开关决定是否输出详细日志。

## 使用方法

1. 进入 **AI 发布 → API 配置**，填写 API Key、Base URL 和模型并保存。
2. 进入 **AI 发布 → 指令模板**，维护站点信息、标题摘要要求以及 GEO 写作/检测规则。
3. 进入 **AI 发布 → 任务管理**，创建任务，选择指令模板与分类，设置生成数量、发布时间、生效范围并按需暂停任务。
4. 在任务页或生成结果页触发标题摘要生成；插件将结果写入 `{prefix}ai_publish_entries`。
5. 触发正文生成与发布，或等待 WP-Cron 每分钟检查并按计划自动执行。
6. 在文章编辑器的 GEO 侧边栏中，对当前草稿执行“GEO 改写”或“GEO 检测”。
7. 在 **AI 发布 → 运行日志** 查看执行记录；在 **AI 发布 → 检查更新** 检查远程版本。

## 项目结构

| 路径 | 作用 |
| --- | --- |
| `wordpress-ai-publish.php` | 插件入口；按依赖顺序加载模块、注册激活/停用钩子、调度定时任务 |
| `includes/config.php` | 默认配置、语言列表、配置合并与清理 |
| `includes/task-status.php` | 任务状态与运行日志读写 |
| `includes/db-entries.php` | 自定义表 `{prefix}ai_publish_entries` 的建表与 CRUD |
| `includes/class-ai-publisher-core.php` | AI API 调用、标题/摘要/正文生成、标签与发布逻辑 |
| `includes/ajax-handlers.php` | 后台生成、保存、删除、发布、进度等 AJAX 路由 |
| `includes/class-geo-rewrite.php` | GEO 文章改写与质量检测引擎 |
| `includes/geo-ajax-handlers.php` | GEO 改写与检测的 AJAX 路由 |
| `includes/admin-menu.php` | 后台菜单、设置页面、资源入队和 Gutenberg 侧边栏脚本注册 |
| `includes/auto-updater.php` | 通用 WordPress 插件/主题在线升级客户端 |
| `admin.js` / `admin.css` | 后台任务页交互与样式 |
| `assets/geo-sidebar.js` / `assets/geo-sidebar.css` | Gutenberg GEO 改写与检测侧边栏 |
| `README.txt` | WordPress 插件说明、版本兼容信息与更新日志 |
| `GEO-PROMPT-IMPROVEMENTS.md` | GEO Prompt 设计改进记录 |
| `docs/` | 项目记忆与开发规范文档 |

## WordPress 部署信息

- 项目目录：`wordpress-ai-publish/`（独立插件仓库）。
- 本地域名、Web Root、数据库名、主题和其他插件：由宿主 WordPress 站点提供；本仓库不包含完整站点，因此不在此硬编码。
- 主要插件：本插件自身。
- Git 仓库：<https://github.com/xulongzhuiyi/wordpress-ai-publish>。
- 在线更新地址：`https://update.xu-long.com/plugins/wordpress-ai-publish.json`。
- 部署方式：将插件目录打包并在 WordPress 后台上传/覆盖安装；在线更新由自托管更新服务提供。更新服务端与发布压缩包不在本仓库内。
- 特殊配置：配置保存在 `wp_ai_publish_config` 选项；日志保存在 `wp_ai_publish_log` 选项；自定义表为 `{prefix}ai_publish_entries`。
- 开发注意事项：修改前检查 `git status`；不要把 API Key、站点数据库导出、`.opencode`、`.DS_Store` 或 `.claude/` 提交到仓库。

## 项目文档与项目记忆

- AI 工作入口：[AGENTS.md](AGENTS.md)
- Claude Code 入口：[CLAUDE.md](CLAUDE.md)
- 当前状态：[docs/STATUS.md](docs/STATUS.md)
- 需求与验收：[docs/REQUIREMENTS.md](docs/REQUIREMENTS.md)
- 技术架构：[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- 决策记录：[docs/DECISIONS.md](docs/DECISIONS.md)
- 避坑记录：[docs/PITFALLS.md](docs/PITFALLS.md)
- 开发日志：[docs/DEVLOG.md](docs/DEVLOG.md)
- 后台 UI 改版文档：[docs/ui/README.md](docs/ui/README.md)
- 安全策略：[SECURITY.md](SECURITY.md)
- WordPress 更新日志与兼容元数据：[README.txt](README.txt)

## 常见问题

- **提示 API Key 未配置**：进入“AI 发布 → API 配置”填写并保存密钥。
- **定时任务没有执行**：WP-Cron 依赖站点访问触发；检查任务是否暂停、是否在生效时间范围内，以及站点 WP-Cron 是否可用。
- **分类被删除或任务分类不存在**：日志会出现警告；请在任务管理中更新或删除失效分类。
- **检查不到更新**：确认 `Update URI` 指向的远程 JSON 可访问、远程版本高于当前版本；更新客户端会缓存远程数据。
- **GEO 改写失败**：检查 API 配置、运行日志和当前文章内容；API 返回非 JSON 或网络异常时不会覆盖原文章。

## 版本信息

- Current Version: v3.8.1
- 版本变更历史：见 [README.txt](README.txt) 的 `Changelog`
- 许可证：The Unlicense，见 [LICENSE](LICENSE)
