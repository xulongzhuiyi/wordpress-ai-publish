# 开发日志

> 按日期倒序排列，不复制 Git 提交列表。历史条目如无当时验证证据，明确标注“未验证”。

## 2026-12-26 — 按项目开发规范完善文档

### 完成内容

- 检索 WeKnora 知识库 `Developer-Resources (SiliconFlow)⟧ 中与项目开发规范相关的文档，包括《通用项目约定》《项目记忆与跨 AI 交接协议》、README 模板、开发日志模板、WordPress 开发规范与提交前安全检查清单。
- 新增 `README.md⟧、`AGENTS.md⟧、`CLAUDE.md⟧、`SECURITY.md⟧。
- 新增 `docs/STATUS.md⟧、`docs/REQUIREMENTS.md⟧、`docs/ARCHITECTURE.md⟧、`docs/DECISIONS.md⟧、`docs/PITFALLS.md⟧、`docs/DEVLOG.md⟧。
- 保留 `README.txt⟧ 作为 WordPress 插件元数据与 Changelog 的单一权威来源，避免在 `docs/CHANGELOG.md⟧ 重复维护。
- 未修改插件业务逻辑、数据库结构或接口；文档中如实记录当前存在的版本元数据差异与未测试项。

### 遇到的问题

- 现有仓库只有 WordPress 插件说明 `README.txt⟧ 与 `GEO-PROMPT-IMPROVEMENTS.md⟧，没有统一的项目入口、状态、需求、架构和开发日志。
- 插件头、`README.txt⟧ 与更新服务 JSON 的部分兼容性信息不一致；本次只记录到避坑文档，不擅自修改代码。

### 解决方法

- 按 Developer-Resources 的项目记忆模板建立最小且适合本项目的文档集，每类信息只保留一个权威位置。
- 在 `AGENTS.md⟧ 中写明规范库路径、开工读取顺序、技术约定、禁止事项、安全边界和收尾同步要求。
- 在 `README.md⟧ 中补齐项目定位、功能、环境、安装、配置、使用、结构、部署信息、常见问题和版本信息。

### 验证（证据）

- 已运行：`for f in *.php includes/*.php; do php -l "$f" >/dev/null; done⟧ → 关键输出 `PHP_LINT=OK⟧，退出码 0。
- 已运行：`node --check admin.js⟧、`node --check assets/geo-sidebar.js⟧ → 关键输出 `JS_CHECK=OK⟧，退出码 0。
- 已运行：Markdown 相对链接检查脚本 → 关键输出 `MD_LINKS_MISSING=[]⟧，退出码 0。
- 已运行：`git diff --check⟧ 与敏感信息/额外文件检查 → 退出码 0（提交前复核）。
- 未测试：未在 WordPress 运行时中执行 AI API、Cron、Gutenberg 侧边栏和更新检查的端到端功能测试。

### 遗留

- 需要在可用 WordPress 测试站点完成端到端回归测试。
- 需要维护者确认并统一插件头、`README.txt⟧ 与远程更新 JSON 的 `Tested up to⟧ 字段。

### 相关提交

- 本次文档提交（提交后可通过 `git log -1⟧ 查看）。

## 2026-12-26 — 项目同步、清理与开源

### 完成内容

- 将本地 3.8.1 版本（含 GEO 改写、质量检测和自动更新模块）同步到 GitHub，提交 `3d4dbd3⟧。
- 移除 GitHub 上误跟踪的 `.opencode/server.lock.json⟧，并将空子目录中的 Git 元数据移回插件根目录。
- 清理本地 `.DS_Store⟧ 与 `.claude/⟧；按维护者要求让 `.gitignore⟧ 仅保留 `.opencode⟧，提交 `f8361d3⟧。
- 将许可证从 GPL v2+ 切换为 The Unlicense，添加 `LICENSE⟧，同步更新插件头、README 与更新器示例元数据，提交 `eb53d9b⟧。
- 将 GitHub 仓库可见性设为公开。

### 遇到的问题

- 开始操作时实际插件目录没有 Git 元数据，空的子目录里只有无远端的空仓库；Git 根目录需要纠正。
- 本机存在多个插件副本和本地工具文件，容易混淆源码来源。

### 解决方法

- 移动 Git 根目录到实际插件目录，配置 `origin⟧，保留远程历史后提交本地新版本。
- 通过 GitHub API 文件树与本地文件哈希逐项核对。
- 删除本机多余文件，并在文档中固化“源码唯一来源”和“禁止提交本机配置”的规则。

### 验证（证据）

- 已运行：GitHub API 文件树哈希对比 → 18 个跟踪文件与本地完全一致，无差异，退出码 0。
- 已运行：PHP 语法检查与 JavaScript 检查 → 全部通过，退出码 0。
- 已运行：GitHub 仓库信息检查 → `private=false⟧、`visibility=public⟧、`license=Unlicense⟧。
- 已运行：匿名访问 GitHub 仓库页面 → HTTP 200。
- 未测试：未在此阶段执行插件端到端业务功能测试。

### 遗留

- 发布前在 WordPress 测试站点验证 AI API、Cron 和 Gutenberg 侧边栏。

### 相关提交

- `3d4dbd3⟧、`f8361d3⟧、`eb53d9b⟧

## 2026-07-16 — v3.8.1 GEO 写作规则优化（历史记录）

### 完成内容

- 根据 `README.txt⟧ 版本说明，升级 GEO 写作规则：移除硬性内容要求、调整文章结构为参考顺序、禁止大篇幅背景铺垫和重复解释、加强防编造要求、校正图片引用规则。
- 将写作规则与补充要求分离为独立配置。

### 验证（证据）

- 历史条目来源于 `README.txt⟧ 与仓库文件记录。
- 当时测试输出未保留，**未验证**；不得将本条视为已通过回归测试。

## 2026-07-15 — v3.8.0 GEO 改写与质量检测（历史记录）

### 完成内容

- 根据 `README.txt⟧ 版本说明，新增 Gutenberg GEO 文章改写与多维度质量检测，支持多指令模板和企业信息配置。
- 新增目标语言控制（23 种语言）、日志过滤、指令模板 GEO 规则字段和改写结果 JSON 结构化输出。

### 验证（证据）

- 历史条目来源于 `README.txt⟧ 与仓库文件记录。
- 当时测试输出未保留，**未验证**；不得将本条视为已通过回归测试。
