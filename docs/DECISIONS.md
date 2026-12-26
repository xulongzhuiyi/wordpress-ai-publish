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

项目使用 The Unlicense，根目录提供 `LICENSE⟧，插件头、`README.txt⟧、更新器元数据和 README 同步声明；GitHub 仓库可见性设为公开。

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
- B：项目根目录 `.env⟧ 与本地文件保存配置和条目。

### 决定

- 插件配置和任务定义保存在 `wp_ai_publish_config⟧ option。
- 日志、任务状态使用 WordPress options。
- 生成条目保存在 `{prefix}ai_publish_entries⟧ 自定义表。

### 原因

- 与 WordPress 生命周期、权限和备份体系一致。
- 不需要让插件目录可写，也不需要把密钥写入代码仓库。
- 自定义表支持按 `task_id⟧、发布状态和创建时间索引查询。

### 被否决方案

- 仓库内 `.env⟧ 或 JSON 文件容易误提交敏感信息，也不适合多站点/多任务运行。

### 后续影响

- 数据库结构变化必须提供升级逻辑并更新 `wp_ai_publish_db_version⟧。
- 站点数据库备份可能包含 API Key，备份文件不得提交到 Git。
- 项目不创建 `.env.example⟧；README 只说明后台配置项。

## ADR-003：使用自托管在线升级客户端

日期：2026-12-26（既有实现基线）
状态：Accepted

### 背景

插件需要脱离 WordPress.org 插件目录独立分发，并在后台检查新版本。

### 备选方案

- A：复用通用组件 `includes/auto-updater.php⟧，读取插件头 `Update URI⟧。
- B：发布到 WordPress.org 并依赖官方更新系统。
- C：仅手工上传压缩包升级。

### 决定

保留自托管更新客户端：插件头提供 `Update URI⟧，远程 JSON 位于 `https://update.xu-long.com/plugins/wordpress-ai-publish.json⟧。

### 原因

插件可独立发布与分发，同时复用 WordPress 更新界面与详情弹窗。

### 被否决方案

- WordPress.org 发布流程和审核约束不符合当前独立分发方式。
- 纯手工升级无法提供后台版本提示和统一更新体验。

### 后续影响

- 发布时必须同步插件头版本、`README.txt⟧、更新服务 JSON 和发布压缩包。
- `includes/auto-updater.php⟧ 是通用组件，非升级任务不得擅自改变其行为。
- 远程版本数据按一天缓存，验证更新前需考虑缓存行为。

## ADR-004：采用 Developer-Resources 项目记忆文档集

日期：2026-12-26
状态：Accepted

### 背景

项目已经公开并需要支持未来维护者与 AI 接手，维护者要求按腾讯知识库中的项目开发规范完善相关文档。

### 备选方案

- A：只保留 `README.txt⟧，不做项目记忆文档。
- B：建立 README、AGENTS、CLAUDE、STATUS、REQUIREMENTS、ARCHITECTURE、DECISIONS、PITFALLS、SECURITY、DEVLOG 等项目记忆文档，并让 `README.txt⟧ 继续作为 WordPress 发布元数据与 Changelog 的单一来源。

### 决定

采用方案 B。每类信息只维护一个权威位置，`CLAUDE.md⟧ 仅指向 `AGENTS.md⟧；不额外创建与 `README.txt⟧ 重复的 Changelog 文件。

### 原因

符合 Developer-Resources 的《通用项目约定》《项目记忆与跨 AI 交接协议》和 README/项目记忆模板，便于开工恢复现场和收尾同步。

### 被否决方案

- 单一大文件会造成职责混杂和重复维护。
- 单独的 `docs/CHANGELOG.md⟧ 会与现有 `README.txt⟧ 的 WordPress Changelog 重复。

### 后续影响

- 每次实质任务结束更新 STATUS 与 DEVLOG，出现新坑或正式决策时更新对应文档。
- 文档保持简短、事实准确，不虚构测试结果。
