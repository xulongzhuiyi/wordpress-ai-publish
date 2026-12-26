# 项目决策记录

> 状态：Proposed / Accepted / Rejected / Deprecated / Superseded

## ADR-001：采用 The Unlicense 作为完全开放许可证

日期：2026-12-26
状态：Accepted

### 背景

维护者要求项目公开，并采用“完全不限制别人使用”的开放协议。

### 备选方案

- A：The Unlicense（公有领域奉献）。
- B：MIT License（保留版权与许可声明要求）。
- C：GPL v2 或更高版本（保留复制传染性条款）。

### 决定

项目使用 The Unlicense，根目录提供 `LICENSE`，插件头、`README.txt`、更新器元数据和 README 同步声明；GitHub 仓库可见性设为公开。

### 原因

The Unlicense 放弃版权限制，允许复制、修改、发布、商用和再分发，无需署名，最符合“不限制别人使用”的要求。

### 被否决方案

- MIT 仍要求保留版权与许可声明。
- GPL v2+ 具有复制传染性及分发义务。

### 后续影响

- 仓库不得重新加入 GPL 或其他限制性许可证声明。
- 新文件和衍生分发应继续遵守 The Unlicense。
- 软件按“AS IS”提供，无质量或适用性担保。

## ADR-002：配置与生成数据使用 WordPress 自有存储

日期：2026-12-26（既有实现基线）
状态：Accepted

### 背景

插件运行在 WordPress 内，配置需要跟随站点保存，生成条目需要按任务查询和分页。

### 备选方案

- A：WordPress options 保存配置，自定义表保存生成条目。
- B：项目根目录 `.env` 与本地文件保存配置和条目。

### 决定

- 插件配置和任务定义保存在 `wp_ai_publish_config` option。
- 日志、任务状态使用 WordPress options。
- 生成条目保存在 `{prefix}ai_publish_entries` 自定义表。

### 原因

- 与 WordPress 生命周期、权限和备份体系一致。
- 不需要让插件目录可写，也不需要把密钥写入代码仓库。
- 自定义表支持按 `task_id`、发布状态和创建时间索引查询。

### 被否决方案

- 仓库内 `.env` 或 JSON 文件容易误提交敏感信息，也不适合多站点/多任务运行。

### 后续影响

- 数据库结构变化必须提供升级逻辑并更新 `wp_ai_publish_db_version`。
- 站点数据库备份可能包含 API Key，备份文件不得提交到 Git。
- 项目不创建 `.env.example`；README 只说明后台配置项。

## ADR-003：使用自托管在线升级客户端

日期：2026-12-26（既有实现基线）
状态：Accepted

### 背景

插件需要脱离 WordPress.org 插件目录独立分发，并在后台检查新版本。

### 备选方案

- A：复用通用组件 `includes/auto-updater.php`，读取插件头 `Update URI`。
- B：发布到 WordPress.org 并依赖官方更新系统。
- C：仅手工上传压缩包升级。

### 决定

保留自托管更新客户端：插件头提供 `Update URI`，远程 JSON 位于 `https://update.xu-long.com/plugins/wordpress-ai-publish.json`。

### 原因

插件可独立发布与分发，同时复用 WordPress 更新界面与详情弹窗。

### 被否决方案

- WordPress.org 发布流程和审核约束不符合当前独立分发方式。
- 纯手工升级无法提供后台版本提示和统一更新体验。

### 后续影响

- 发布时必须同步插件头版本、`README.txt`、更新服务 JSON 和发布压缩包。
- `includes/auto-updater.php` 是通用组件，非升级任务不得擅自改变其行为。
- 远程版本数据按一天缓存，验证更新前需考虑缓存行为。

## ADR-004：采用 Developer-Resources 项目记忆文档集

日期：2026-12-26
状态：Accepted

### 背景

项目已经公开并需要支持未来维护者与 AI 接手，维护者要求按腾讯知识库中的项目开发规范完善相关文档。

### 备选方案

- A：只保留 `README.txt`，不做项目记忆文档。
- B：建立 README、AGENTS、CLAUDE、STATUS、REQUIREMENTS、ARCHITECTURE、DECISIONS、PITFALLS、SECURITY、DEVLOG 等项目记忆文档，并让 `README.txt` 继续作为 WordPress 发布元数据与 Changelog 的单一来源。

### 决定

采用方案 B。每类信息只维护一个权威位置，`CLAUDE.md` 仅指向 `AGENTS.md`；不额外创建与 `README.txt` 重复的 Changelog 文件。

### 原因

符合 Developer-Resources 的《通用项目约定》《项目记忆与跨 AI 交接协议》和 README/项目记忆模板，便于开工恢复现场和收尾同步。

### 被否决方案

- 单一大文件会造成职责混杂和重复维护。
- 单独的 `docs/CHANGELOG.md` 会与现有 `README.txt` 的 WordPress Changelog 重复。

### 后续影响

- 每次实质任务结束更新 STATUS 与 DEVLOG，出现新坑或正式决策时更新对应文档。
- 文档保持简短、事实准确，不虚构测试结果。

## ADR-005：后台 UI 改版采用固定版本国内 CDN 与分批门控实施

日期：2026-12-26
状态：Accepted

### 背景

维护者要求按腾讯知识库中的后台 UI 设计规范和 Web 开发标准规范优化插件后台 UI，并确认：

- 只修改 UI 界面，不修改功能逻辑；
- 新增 Tailwind CSS v4 + Alpine.js 3 + Font Awesome Free 7 + Tabulator 6.3.0，Tabulator 仅用于“生成结果”表格；
- 正式版本资源使用固定版本国内 CDN，避免频繁编译 CSS；
- 按 4 个批次顺序实施；
- Gutenberg GEO 侧边栏是否纳入由 AI 决定。

### 备选方案

- A：维持 WordPress 原生样式与手写 jQuery 表格，不引入新依赖。
- B：按固定版本国内 CDN 引入批准的 UI 技术栈，按阶段 00–08 门控分批改造后台页面。
- C：引入 Tailwind 编译流程并将全部依赖本地打包。

### 决定

采用方案 B：

- 固定版本 CDN：
  - Tailwind CSS v4.3.3：`https://registry.npmmirror.com/@tailwindcss/browser/4.3.3/files/dist/index.global.js`
  - Alpine.js 3.14.1：`https://cdn.bootcdn.net/ajax/libs/alpinejs/3.14.1/cdn.min.js`
  - Font Awesome Free 7.0.0：`https://cdn.bootcdn.net/ajax/libs/font-awesome/7.0.0/css/all.min.css`
  - Tabulator 6.3.0：`https://cdn.bootcdn.net/ajax/libs/tabulator/6.3.0/css/tabulator.min.css`、`https://cdn.bootcdn.net/ajax/libs/tabulator/6.3.0/js/tabulator.min.js`
- 只在插件自己的后台页面通过 WordPress enqueue 加载；Tabulator 仅在“生成结果”页使用，并在 Alpine.js 之前加载。
- 只修改 UI 呈现层，不改动业务逻辑、API、数据库、选项名、权限/Nonce、路由、字段名和更新源。
- 按以下 4 个批次实施，每批完成并经人工验收后再开始下一批：
  1. 共享 UI 基础 + 任务管理列表/表单
  2. 生成结果与控制台 + Tabulator
  3. 指令模板 + API 配置
  4. 运行日志 + 使用教程 + 更新页兼容适配
- Gutenberg GEO 侧边栏不纳入本次改版，保持 WordPress 原生 Gutenberg 组件；后续如需调整另立 UI 工作流。

### 原因

- 固定版本 CDN 符合知识库的技术栈默认选型，减少插件自身的构建与发布复杂度。
- 分阶段门控先确认信息架构、Wireframe 和高保真设计，再进入 Demo 与真实页面，降低 UI 改版破坏业务功能的风险。
- Gutenberg 编辑器与插件管理后台样式体系独立，排除该区域可降低样式冲突和回归风险。

### 被否决方案

- 方案 A 无法满足维护者对统一后台 UI 规范和技术栈的要求。
- 方案 C 与维护者明确选择 CDN、避免频繁编译的要求不一致。

### 后续影响

- Tailwind 浏览器运行时与 WordPress 后台全局样式的隔离必须在 Demo 和真实站点阶段验证；如有冲突，先修复隔离并记录证据，不擅自改变 CDN 方案。
- 所有阶段遵循阶段 00–08、Gate 1、阶段 03 用户确认、Gate 2 与每批人工验收；本次 HF-v1.0 确认后，用户通过 ADR-006 明确授权跳过独立 HTML Demo 与 Gate 2，直接实施真实插件页面。后续新需求仍按门控流程执行。
- 依赖固定版本需在后续升级时单独评估并记录，不使用 `@latest`。

## ADR-006：本次 UI 改版由用户授权直接修改真实插件代码

日期：2026-12-26
状态：Accepted

### 背景

用户于 2026-12-26 确认高保真设计规格 HF-v1.0：“确认 HF-v1.0，进入阶段 04 HTML Demo 开发，并同步 GitHub。” 随后用户明确指示：“不用写html模拟器了，直接修改插件代码吧”。

### 备选方案

- A：仍先制作独立 HTML Demo 并等待 Gate 2，再修改真实插件页面。
- B：按用户最新指令跳过独立 HTML Demo 与 Gate 2，直接在真实插件模板、脚本和样式中落地已确认的 HF-v1.0。

### 决定

采用方案 B。将本次实施视为用户对流程的明确授权调整：直接按四批次范围修改真实插件代码，不创建 HTML 模拟器或 Demo 交付物；保留 ADR-005 的全部技术栈、CDN、Tabulator 使用范围和业务逻辑不修改约束。

### 原因

- 用户已经确认 HF-v1.0，并明确要求直接改真实代码，继续制作 HTML Demo 会偏离最新授权。
- 直接使用真实插件模板可验证现有 PHP 表单、AJAX 接口、Tabulator 数据流与 WordPress 模板结构。

### 被否决方案

- 方案 A 需要额外的静态 Demo 与 Gate 2，在当前明确指令下不再执行。

### 后续影响

- 阶段 04–06 独立 HTML Demo、微互动 Demo 与 Gate 2 在本次改版中标记为“已跳过（用户授权）”。
- 文档与验收记录必须写明真实验证环境与未在真实 WordPress 站点验证的限制，不能把本地模板验证写成真实站点端到端回归。
- 真实插件修改仍只涉及 UI 呈现层；业务逻辑、AJAX action、字段名、数据库、权限/Nonce、路由、Prompt 规则与更新源保持不变。
