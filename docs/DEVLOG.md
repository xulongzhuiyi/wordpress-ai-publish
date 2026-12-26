# 开发日志

> 按日期倒序排列，不复制 Git 提交列表。历史条目如无当时验证证据，明确标注“未验证”。

## 2026-12-26 — HF-v1.0 确认后直接实施真实插件 UI（跳过独立 HTML Demo）

### 完成内容

- 记录用户对高保真设计规格的确认：“确认 HF-v1.0，进入阶段 04 HTML Demo 开发，并同步 GitHub。”
- 记录用户随后明确授权流程调整：“不用写html模拟器了，直接修改插件代码吧”；新增 ADR-006，将阶段 04–06 独立 HTML Demo 与 Gate 2 标记为“已跳过（用户授权）”，直接在真实插件模板、`admin.js` 与 `admin.css` 中实施四批次 UI 改造。
- 共享基础：插件后台页通过 WordPress enqueue 加载固定版本 Tailwind CSS 4.3.3、Alpine.js 3.14.1、Font Awesome Free 7.0.0；Tabulator 6.3.0 仅用于“生成结果”页；Tailwind 只输出 theme + utilities，不加载全局 Preflight。
- 任务管理：列表页新增任务状态摘要条、桌面任务表、手机任务卡片与更多菜单；任务表单新增章节导航、Alpine 发布频率显隐、分类新增、固定保存栏。
- 生成结果与控制台：使用 Tabulator 6.3.0 渲染结果，保留服务端分页/筛选/排序；新增 Filter Bar、批量选择、列显隐、侧边编辑抽屉；手机端显示勾选、标题（含状态）与 44×44 图标操作按钮，内部横向溢出为 0。
- 指令模板与 API 配置：模板列表/编辑表面化、GEO 规则默认折叠、导入默认值；API Key 显示/隐藏与安全说明。
- 运行日志、教程与更新页：结构化日志详情与模块过滤、Switch 开关、清除确认；教程页内目录与阅读区；在线更新页以 `body.wp-ai-update-compat` + `admin.css` 做兼容适配，未修改 `includes/auto-updater.php`。
- 统一确认弹窗、Toast、错误提示关闭按钮、确认弹窗焦点陷阱、`prefers-reduced-motion` 降级与“跳到主内容”链接。
- 未修改业务逻辑、AJAX action、数据库结构、字段名、权限/Nonce、路由、Prompt 规则或更新源；Gutenberg GEO 侧边栏未修改。

### 遇到的问题

- Tailwind 浏览器运行时的默认 Preflight 可能重置 WordPress 后台原生样式。
- 手机端 Tabulator 在 `fitColumns` 下因多列最小宽度之和超过视口，操作列被挤出可见区域。
- 在线更新页由独立组件 `includes/auto-updater.php` 输出，且不在 `wp-ai-publish*` page slug 范围内，原先不会获得后台样式。
- 旧版使用 `window.alert/confirm`，没有统一视觉、焦点陷阱和可关闭的错误提示。

### 解决方法

- Tailwind 仅加载 `tailwindcss/theme.css` 与 `tailwindcss/utilities.css`，跳过 Preflight；全部新 Token/组件样式限定在 `.wp-ai-admin` 或更新页 `body.wp-ai-update-compat` 作用域内。
- 手机端隐藏摘要/分类/状态列/时间列，将状态徽章并入标题单元格；通过 Tabulator 列定义调整标题最小宽度与紧凑操作列，操作按钮保持 44×44 触控面积。
- 增加后台 page slug 识别与 `admin_body_class`，更新页仅加载 `admin.css`；用更高特异性的作用域规则覆盖 `.wpu-card`、`.wpu-badge`、`.wpu-source` 等现有输出，保持通用升级组件独立维护。
- 用统一 Dialog/Toast 替换原生提示；确认弹窗支持 Esc、Tab/Shift+Tab 焦点循环与关闭后返回焦点；错误 Toast 保留关闭按钮，不自动消失。

### 验证（证据）

- 已运行：全量 PHP lint、`node --check admin.js`、`node --check assets/geo-sidebar.js`、`git diff --check` → 全部通过。
- 已运行：真实插件模板临时渲染环境（WordPress 函数桩 + 真实 `admin-menu.php`、`admin.js`、`admin.css`）浏览器回归 → 8 个页面 × 1440/768/390 共 24 组，控制台错误 0、页面横向溢出 0。
- 已运行：结果表筛选（12→4→12）、编辑抽屉保存 AJAX、批量删除确认、手机端列布局（`__select`/`title`/`__actions`，内部溢出 0，操作按钮 44×44）；任务表单 Alpine 每周/每日切换与新增分类；模板 GEO 折叠与恢复默认；API Key 显示/隐藏与错误 Toast 关闭；日志展开/清除；确认弹窗焦点陷阱。
- 已运行：在线更新页兼容样式 1440/390 → 容器 `max-width: 64rem`、卡片/徽章/来源块覆盖生效、页面溢出 0；更新页仅加载 `admin.css`，结果页脚本依赖顺序为 Tailwind → Tabulator → admin.js → Alpine。
- 未测试：尚未把本轮 `main` 版本安装到真实 WordPress 测试站点，未验证 WP 后台外壳样式隔离、Sticky 偏移、Gutenberg GEO 侧边栏隔离与 AI 生成/发布端到端业务。

### 遗留

- 需在真实 WordPress 测试站点完成最终视觉与业务回归，并由用户完成阶段 08 验收。
- 发布元数据中 `Tested up to: 6.7` 与 `README.txt` / 更新服务 JSON 的 `6.9.5` 差异仍待维护者确认。

### 相关提交

- 本轮 UI 代码与文档提交并推送至 GitHub `main`（提交后可通过 `git log -1` 查看）。

## 2026-12-26 — 阶段 03 高保真 UI 设计

### 完成内容

- 读取更新后的阶段 03 任务书与验收标准，基于已批准 WF-v1.0 产出高保真设计规格 HF-v1.0。
- 定义 Art Direction、语义 Design Tokens、Typography/Color/Spacing/Surface/Radius/Shadow/Z-index、少边框与功能性边框例外、组件样式与交互状态矩阵。
- 产出 Motion Specification（HF-Motion-v1.0），明确 P0/P1/P2、Duration/Easing、reduced-motion 和降级策略。
- 产出验证点与待验证参数（HF-Validation-v1.0），记录规范冲突、Tailwind 浏览器运行时风险、图表不适用与 AI 自检。
- 更新 `docs/ui/HANDOFF.md` H-0004、`docs/ui/README.md` 与 `docs/STATUS.md`；未修改 PHP/JS/CSS 或业务配置，未创建可运行 Demo。

### 遇到的问题

- 阶段 03 任务书包含通用的“高级布局”提示，但后台信息密集页面应优先采用后台规范的标准 Data Workspace/Settings Layout；已按执行总指令优先级记录为 C-01。
- Tailwind CSS v4 浏览器运行时与 WordPress 后台全局样式的隔离仍需真实浏览器验证；当前按用户确认的 CDN 方案保留，并记录为 Demo 验证项。

### 解决方法

- 采用 WordPress 原生、Surface-first、少边框、克制动效的高保真视觉方向；主色/状态色/控件边界/焦点环均计算对比度并记录。
- P0 覆盖所有实际交互元素；P1 仅选择 Accordion、Dialog/Drawer、Toast、必要 Tooltip 与轻量反馈；P2 高级动效不采用。
- 阶段 03 完成后停在独立强制确认点，等待用户确认 HF-v1.0；未确认前不进入阶段 04 Demo。

### 验证（证据）

- 已运行：对比度计算 → 主要文本 15.89:1、辅助文本 5.53:1、白字/主色 5.17:1、控件边界 3.24:1、焦点环 5.17:1 等关键组合达到 WCAG AA 目标，退出码 0。
- 已运行：Markdown 相对链接/格式检查 → 19 个 Markdown 文件、74 个相对链接、`MD_LINKS_MISSING=[]`、无未闭合代码围栏，退出码 0。
- 已运行：文件范围检查 → `NO_PHP_JS_CSS_CHANGES`，退出码 0。
- 未测试：未在真实浏览器/WP 后台验证视觉效果、Tailwind 隔离、Tabulator 高度和响应式；阶段 04–06 Demo 与阶段 07 测试站点将补充证据。

### 遗留

- 等待用户明确确认 HF-v1.0（视觉方向、Tokens、组件与状态、Motion、响应式/无障碍与验证点）；确认后才能进入阶段 04。

### 相关提交

- 本轮阶段 03 文档后随 HF-v1.0 确认与真实插件 UI 实施一并提交并推送至 GitHub `main`（见最新条目）。

## 2026-12-26 — Gate 1 批准与阶段文档同步

### 完成内容

- 用户明确批准 Gate 1：Wireframe WF-v1.0，全部范围内页面。
- 更新阶段 02 验收记录（02-M9、02-U1、02-U2）与阶段交接记录 H-0002/H-0003，记录用户原话、批准版本、页面范围、排除项与批准日期。
- 更新 UI 项目说明、项目状态与决策文档，确认下一阶段为阶段 03 高保真 UI 设计；阶段 03 完成后仍须等待用户单独确认。
- 同步本轮 UI 阶段文档及此前 Markdown 格式修复到 GitHub。

### 遇到的问题

- 无阻塞问题；需确保用户批准记录绑定版本和范围，不能以 AI 自检代替用户批准。

### 解决方法

- 在 `docs/ui/02-wireframe-and-gate1.md`、`docs/ui/HANDOFF.md`、`docs/ui/README.md` 与 `docs/STATUS.md` 中统一记录 Gate 1 已批准状态。
- 保留阶段 03 与 Gate 2 的独立人工确认要求，未越权修改真实 UI 代码。

### 验证（证据）

- 用户批准原文摘要：“批准WF-v1.0，全部范围内页面，同步到GitHub。”
- 已运行：Markdown 格式、代码围栏与相对链接检查 → 通过，退出码 0。
- 已运行：文件变更范围检查 → 仅 Markdown 文档变更，未修改 PHP/JS/CSS 业务代码。
- 已运行：Git Diff 检查与敏感信息检查 → 通过，退出码 0。
- 未测试：真实 WordPress 后台视觉与交互验证仍留待后续 Demo 与阶段 07 测试站点批次。

### 遗留

- 阶段 03 高保真 UI 设计尚未开始；完成后需按规范提交用户确认。

### 相关提交

- 本次 UI 阶段文档同步提交（提交后可通过 `git log -1` 查看）。

## 2026-12-26 — 后台 UI 改版阶段 00–02 文档规划

### 完成内容

- 读取更新后的 WeKnora 知识库：`ui-optimization-execution.md`、`web-development.md`、`admin-design-system.md`、阶段 00/01/02 任务书与验收标准。
- 建立 `docs/ui/` 文档目录，完成阶段 00 技术审查、阶段 01 信息架构与布局设计、阶段 02 低保真 Wireframe（WF-v1.0）与阶段交接记录。
- 记录用户确认的范围、技术栈和方案：只修改 UI 层；使用 Tailwind CSS v4 + Alpine.js 3 + Font Awesome Free 7 + Tabulator 6.3.0（Tabulator 仅用于生成结果表）；采用固定版本国内 CDN；按 4 个批次实施。
- 在用户授权范围内决定：Gutenberg GEO 侧边栏不纳入本次后台 UI 改版，保留 WordPress 原生 Gutenberg 组件。
- 修复项目既有 Markdown 文档中未闭合的代码标记格式，并同步更新 `README.md`、`AGENTS.md`、`docs/STATUS.md`、`docs/DECISIONS.md`。
- 未修改任何 PHP、JavaScript、CSS 或业务配置。

### 遇到的问题

- 本次 UI 优化属于后台 UI 改版，按知识库必须走阶段 00–08 门控流程，不能确认方案后直接修改真实页面。
- Tailwind 浏览器运行时可能对 WordPress 后台全局样式产生 Preflight/reset 影响，需要在 Demo 和真实 WordPress 站点阶段验证隔离方案。
- 仓库内没有现成的 WordPress 后台截图或浏览器验收基线，当前只能基于代码与知识库完成阶段 00–02。

### 解决方法

- 严格停在阶段 02 Gate 1，提交 WF-v1.0 供用户审核；在 Gate 1 明确批准前不进入阶段 03、不制作高保真 Demo、不改真实 UI 代码。
- 将技术风险、业务不可触碰区域、响应式重排和四批次顺序写入阶段文档与交接记录。
- 使用固定版本 CDN 地址并预先验证可达性。

### 验证（证据）

- 已运行：CDN 可用性检查，Tailwind/Alpine/Font Awesome/Tabulator 五个 URL 均返回 HTTP 200，退出码 0。
- 已运行：Markdown 相对链接检查脚本 → 16 个 Markdown 文件、50 个相对链接、`MD_LINKS_MISSING=[]`，退出码 0。
- 已运行：文件范围检查 → `NO_PHP_JS_CSS_CHANGES`，退出码 0。
- 未测试：尚未在真实 WordPress 后台或浏览器中验证 Tailwind、Alpine、Font Awesome、Tabulator 的视觉与交互；该验证安排在后续阶段 04–06 Demo 与阶段 07 测试站点批次。

### 遗留

- Gate 1 随后于本日获批，见上方“Gate 1 批准与阶段文档同步”。
- 后续阶段须验证 Tailwind 浏览器运行时与 WordPress 后台的样式隔离、Tabulator 与现有 AJAX 接口兼容，以及 1920–390 视口和无障碍要求。

### 相关提交

- 随本次 Gate 1 后文档同步提交。

## 2026-12-26 — 按项目开发规范完善文档

### 完成内容

- 检索 WeKnora 知识库 `Developer-Resources (SiliconFlow)` 中与项目开发规范相关的文档，包括《通用项目约定》《项目记忆与跨 AI 交接协议》、README 模板、开发日志模板、WordPress 开发规范与提交前安全检查清单。
- 新增 `README.md`、`AGENTS.md`、`CLAUDE.md`、`SECURITY.md`。
- 新增 `docs/STATUS.md`、`docs/REQUIREMENTS.md`、`docs/ARCHITECTURE.md`、`docs/DECISIONS.md`、`docs/PITFALLS.md`、`docs/DEVLOG.md`。
- 保留 `README.txt` 作为 WordPress 插件元数据与 Changelog 的单一权威来源，避免在 `docs/CHANGELOG.md` 重复维护。
- 未修改插件业务逻辑、数据库结构或接口；文档中如实记录当前存在的版本元数据差异与未测试项。

### 遇到的问题

- 现有仓库只有 WordPress 插件说明 `README.txt` 与 `GEO-PROMPT-IMPROVEMENTS.md`，没有统一的项目入口、状态、需求、架构和开发日志。
- 插件头、`README.txt` 与更新服务 JSON 的部分兼容性信息不一致；本次只记录到避坑文档，不擅自修改代码。

### 解决方法

- 按 Developer-Resources 的项目记忆模板建立最小且适合本项目的文档集，每类信息只保留一个权威位置。
- 在 `AGENTS.md` 中写明规范库路径、开工读取顺序、技术约定、禁止事项、安全边界和收尾同步要求。
- 在 `README.md` 中补齐项目定位、功能、环境、安装、配置、使用、结构、部署信息、常见问题和版本信息。

### 验证（证据）

- 已运行：`for f in *.php includes/*.php; do php -l "$f" >/dev/null; done` → 关键输出 `PHP_LINT=OK`，退出码 0。
- 已运行：`node --check admin.js`、`node --check assets/geo-sidebar.js` → 关键输出 `JS_CHECK=OK`，退出码 0。
- 已运行：Markdown 相对链接检查脚本 → 关键输出 `MD_LINKS_MISSING=[]`，退出码 0。
- 已运行：`git diff --check` 与敏感信息/额外文件检查 → 退出码 0（提交前复核）。
- 未测试：未在 WordPress 运行时中执行 AI API、Cron、Gutenberg 侧边栏和更新检查的端到端功能测试。

### 遗留

- 需要在可用 WordPress 测试站点完成端到端回归测试。
- 需要维护者确认并统一插件头、`README.txt` 与远程更新 JSON 的 `Tested up to` 字段。

### 相关提交

- 本次文档提交（提交后可通过 `git log -1` 查看）。

## 2026-12-26 — 项目同步、清理与开源

### 完成内容

- 将本地 3.8.1 版本（含 GEO 改写、质量检测和自动更新模块）同步到 GitHub，提交 `3d4dbd3`。
- 移除 GitHub 上误跟踪的 `.opencode/server.lock.json`，并将空子目录中的 Git 元数据移回插件根目录。
- 清理本地 `.DS_Store` 与 `.claude/`；按维护者要求让 `.gitignore` 仅保留 `.opencode`，提交 `f8361d3`。
- 将许可证从 GPL v2+ 切换为 The Unlicense，添加 `LICENSE`，同步更新插件头、README 与更新器示例元数据，提交 `eb53d9b`。
- 将 GitHub 仓库可见性设为公开。

### 遇到的问题

- 开始操作时实际插件目录没有 Git 元数据，空的子目录里只有无远端的空仓库；Git 根目录需要纠正。
- 本机存在多个插件副本和本地工具文件，容易混淆源码来源。

### 解决方法

- 移动 Git 根目录到实际插件目录，配置 `origin`，保留远程历史后提交本地新版本。
- 通过 GitHub API 文件树与本地文件哈希逐项核对。
- 删除本机多余文件，并在文档中固化“源码唯一来源”和“禁止提交本机配置”的规则。

### 验证（证据）

- 已运行：GitHub API 文件树哈希对比 → 18 个跟踪文件与本地完全一致，无差异，退出码 0。
- 已运行：PHP 语法检查与 JavaScript 检查 → 全部通过，退出码 0。
- 已运行：GitHub 仓库信息检查 → `private=false`、`visibility=public`、`license=Unlicense`。
- 已运行：匿名访问 GitHub 仓库页面 → HTTP 200。
- 未测试：未在此阶段执行插件端到端业务功能测试。

### 遗留

- 发布前在 WordPress 测试站点验证 AI API、Cron 和 Gutenberg 侧边栏。

### 相关提交

- `3d4dbd3`、`f8361d3`、`eb53d9b`

## 2026-07-16 — v3.8.1 GEO 写作规则优化（历史记录）

### 完成内容

- 根据 `README.txt` 版本说明，升级 GEO 写作规则：移除硬性内容要求、调整文章结构为参考顺序、禁止大篇幅背景铺垫和重复解释、加强防编造要求、校正图片引用规则。
- 将写作规则与补充要求分离为独立配置。

### 验证（证据）

- 历史条目来源于 `README.txt` 与仓库文件记录。
- 当时测试输出未保留，**未验证**；不得将本条视为已通过回归测试。

## 2026-07-15 — v3.8.0 GEO 改写与质量检测（历史记录）

### 完成内容

- 根据 `README.txt` 版本说明，新增 Gutenberg GEO 文章改写与多维度质量检测，支持多指令模板和企业信息配置。
- 新增目标语言控制（23 种语言）、日志过滤、指令模板 GEO 规则字段和改写结果 JSON 结构化输出。

### 验证（证据）

- 历史条目来源于 `README.txt` 与仓库文件记录。
- 当时测试输出未保留，**未验证**；不得将本条视为已通过回归测试。
