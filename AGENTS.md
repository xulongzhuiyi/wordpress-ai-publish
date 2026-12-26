# WordPress AI Publish — AI 工作入口

## 项目简介

WordPress AI Publish 是一个 WordPress 插件，用于 AI 批量生成文章、定时发布，以及在 Gutenberg 中执行 GEO 文章改写与质量检测。项目以 PHP、WordPress API、原生 JavaScript/CSS 为主，不依赖构建工具。

## 规范库

- 本机规范库绝对路径：`/Users/xulong/Work/Developer-Resources`
- 知识库来源：WeKnora `Developer-Resources (SiliconFlow)` 中的项目开发规范。
- 开工时读取：`Instructions/Global/core-rules.md`、`Index/task-routing.md`；项目记忆遵循 `Instructions/Global/project-memory-protocol.md`。
- 若规范库不可用，使用项目内已落地的文档与 WordPress 官方开发规范，不得猜测接口或环境。

## 开工前必读

1. 本文件。
2. 规范库 `Instructions/Global/core-rules.md` 与 `Index/task-routing.md`。
3. [docs/STATUS.md](docs/STATUS.md)、[docs/PITFALLS.md](docs/PITFALLS.md)。
4. 涉及需求、架构或历史取舍时，读取 [docs/REQUIREMENTS.md](docs/REQUIREMENTS.md)、[docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)、[docs/DECISIONS.md](docs/DECISIONS.md)、[docs/DEVLOG.md](docs/DEVLOG.md)。
5. 修改前检查：

```bash
git status --short --branch
git remote -v
git diff
```

## 技术与目录约定

- 技术栈：WordPress 插件，PHP 7.4+（兼容 WordPress 6.0+），原生 JavaScript/CSS；无 Composer/npm 构建步骤。
- 入口文件：`wordpress-ai-publish.php`。
- 核心模块：`includes/config.php`、`task-status.php`、`db-entries.php`、`class-ai-publisher-core.php`、`ajax-handlers.php`、`class-geo-rewrite.php`、`geo-ajax-handlers.php`、`admin-menu.php`、`auto-updater.php`。
- 后台界面：`admin.js`、`admin.css`；Gutenberg 侧边栏：`assets/geo-sidebar.js`、`assets/geo-sidebar.css`。
- 配置存储：WordPress 选项 `wp_ai_publish_config`；日志：`wp_ai_publish_log`；自定义表：`{prefix}ai_publish_entries`。
- 命名约定：PHP 函数和选项使用 `wp_ai_` 前缀；文本域为 `wp-ai-publish`；沿用现有 WordPress 风格与中文注释。
- 代码检查：

```bash
for f in *.php includes/*.php; do php -l "$f"; done
node --check admin.js
node --check assets/geo-sidebar.js
```

当前仓库没有自动化测试套件；涉及 WordPress 运行时、AI API、Cron 或 Gutenberg 的行为，需在测试站点验证并记录证据。

## UI 改版工作流

- 任何后台 UI 改版、界面设计优化任务，先读取 [docs/ui/README.md](docs/ui/README.md)、[docs/ui/HANDOFF.md](docs/ui/HANDOFF.md) 与规范库 `Instructions/Global/ui-optimization-execution.md`。
- 默认严格按阶段 00–08 推进；Gate 1（Wireframe）、阶段 03 高保真确认、Gate 2（Demo）和每批人工验收不得代填或擅自跳过。用户明确指示直接修改真实页面时，以用户最新指令为准，并在 `docs/DECISIONS.md` 与交接记录中写明授权范围。
- 本项目的 UI 改版只允许修改 UI 呈现层，不得改动业务逻辑、API、数据库、选项名、权限/Nonce、路由、表单字段、Prompt 规则或更新源。
- 技术栈经用户批准为 Tailwind CSS v4、Alpine.js 3、Font Awesome Free 7、Tabulator 6.3.0；Tabulator 仅用于“生成结果”表格，资源采用固定版本国内 CDN，并仅通过插件后台页面的 WordPress enqueue 加载。
- Gutenberg GEO 侧边栏不纳入本次后台 UI 改版，不得向 Gutenberg 注入上述后台依赖。
- 未获对应 Gate 批准或用户明确直接实施授权前，不得修改真实页面或业务代码；每个实施批次完成后按用户确认的节奏停下等待验收。
- 当前 UI 改版记录：HF-v1.0 已确认；用户已明确授权跳过独立 HTML Demo/Gate 2，直接实施真实插件 UI（见 [ADR-006](docs/DECISIONS.md) 与 [HANDOFF H-0005](docs/ui/HANDOFF.md)）；该授权只适用于本次改版。

## 允许与禁止

- 必须保持：现有 WordPress 钩子、AJAX action 名称、选项名、数据库列与表名、管理员权限校验、Nonce 校验和输出转义。
- 未经用户确认不得修改：公开接口/钩子、数据库结构、统计字段语义、更新源、依赖或最低 WordPress/PHP 版本、许可证。
- 不得引入未经批准的第三方依赖或主动升级 WordPress/PHP/JS 依赖。
- 不得提交 API Key、Token、密码、数据库导出、日志、`.env`、`.opencode`、`.DS_Store`、`.claude/` 或本机绝对路径配置。
- 不得覆盖用户未提交的修改；不得擅自 `git reset`、`git clean`、强推或改写远程历史。
- 不得修改 `includes/auto-updater.php` 的通用组件行为，除非任务明确涉及升级客户端，并同步更新相关文档。

## 工作规则

- 先读现状再修改；接口、参数或运行环境不确定时，先检查代码、文档或环境，仍不确定就明确说明。
- 只改任务需要的文件；发现无关问题先记录到 [docs/PITFALLS.md](docs/PITFALLS.md) 或在汇报中提出，不擅自扩大范围。
- 修改公共函数、WordPress Hook、AJAX、配置格式或 CSS/JS 时，检查对其他模块的副作用。
- 变更 API 请求、表单/AJAX 输入或数据库操作时，先识别攻击面：输入验证、权限、Nonce、转义、SQL 安全和敏感信息暴露。
- 生成内容或 GEO 结果必须经过 JSON/HTML 解析与验证；不得把 AI 输出当作可信代码直接执行。

## 收尾要求

1. 运行与改动相关的检查；没有运行的功能测试明确写明“未验证”，不得虚构通过。
2. 更新 [docs/STATUS.md](docs/STATUS.md)。
3. 在 [docs/DEVLOG.md](docs/DEVLOG.md) 追加当天记录：目标、修改、验证证据、遗留。
4. 有新坑更新 [docs/PITFALLS.md](docs/PITFALLS.md)；有正式取舍更新 [docs/DECISIONS.md](docs/DECISIONS.md)；需求或架构变化时同步对应文档。
5. 检查 `git diff`、敏感信息和多余文件，确认提交只包含任务相关内容。
6. 仅在用户明确授权时执行 `git commit` / `git push`；汇报实际验证结果、未测试项和 Git 状态。
