# 阶段 03：高保真 UI 设计规格

> 设计规格版本：HF-v1.0
> 日期：2026-12-26
> 状态：已完成 AI 自检；**HF-v1.0 已由用户确认（2026-12-26）**，并已按用户授权直接用于真实插件 UI 改造
> 依据：已批准 Wireframe WF-v1.0、后台管理 UI 设计规范、网页开发标准规范、阶段 00/01 文档。
> 范围：WF-v1.0 已批准的全部后台页面；Gutenberg GEO 侧边栏与业务逻辑不在本次范围。

本文件定义高保真视觉、组件、状态与响应式规格。用户确认 HF-v1.0 后，又明确授权跳过独立 HTML Demo/Gate 2，直接修改真实插件代码（见 ADR-006）；因此本规格已落地到真实插件模板与作用域样式，并通过临时模板浏览器回归验证，真实 WordPress 站点外壳仍需复核。

## 1. Art Direction / 视觉方向

### 1.1 产品气质

- 关键词：**WordPress 原生、专业、克制、清晰、可信、高效率**。
- 视觉感受：像 WordPress 后台里自然长出来的一套运营工作台，而不是独立 SaaS 营销页面；在高信息密度下仍保持清晰层级和稳定扫描节奏。
- 主要受众：站点管理员、内容运营者、维护者；他们频繁处理任务配置、批量发布、日志排错，需要快速判断状态并安全执行操作。

### 1.2 视觉焦点与层级顺序

1. 每个页面的首屏核心工作区：任务/结果/日志的主工作区、任务控制台或设置表单。
2. P0 操作与状态：主按钮、运行状态、错误/警告、保存操作。
3. P1 解释与筛选：说明、筛选、进度、辅助信息。
4. P2/P3 低频详情：高级设置、原始日志详情、列显隐、复制/删除等次级操作。

### 1.3 图像、图标与字体角色

- 不使用品牌插画、Banner 图、背景装饰图或 Emoji。
- 图标统一使用 **Font Awesome Free v7**：侧边栏菜单注册保留 WordPress Dashicon 作为原生外壳例外；插件页面内容区的操作、状态、空状态和折叠图标使用 FA Free 7。
- 字体使用 WordPress 后台系统字体栈，不加载外部 Web Font；代码/日志使用系统等宽字体。
- 数字与时间使用 `tabular-nums`，避免表格、进度和统计值跳动。

### 1.4 借鉴点与明确不采用的风格

- 借鉴：WordPress 后台的原生表单/通知/表格节奏、后台管理规范的 Surface-first 少边框与语义状态体系、Tabulator 的数据工作区组织方式。
- 明确不采用：玻璃拟态、霓虹渐变、装饰性大卡片墙、浮夸阴影、无意义动效、每块内容加边框、全站统一大圆角、Emoji、混用多套图标库。
- 不采用深色主题：WordPress 当前项目未要求自定义暗色后台；Token 仍按语义角色组织，未来可扩展，但本次不交付暗色主题。
- 不采用装饰性高级布局（叠层、错位、出血、偏斜）：后台信息密集，优先采用标准 Data Workspace、Settings Layout、Compact Summary 等模式；任务/模板编辑的 3:9 分栏属于标准设置布局，不计为视觉装饰。

## 2. Design Tokens（已落地，真实 WP 站点待复核）

Design Tokens 在插件页面作用域内以 CSS 变量定义在 `.wp-ai-admin` 下，避免全局污染 WordPress 后台；Tailwind CSS v4 通过变量引用语义 Token，标准间距/字号/布局优先使用 Tailwind 标准尺度。

Token 来源与适用范围说明（已落地，真实 WP 站点待复核）：

- **沿用 WordPress 后台**：系统字体栈、主操作蓝 `#2271b1`、中性页面背景 `#f0f0f1`、次级表面 `#f6f7f7`、控件边界 `#8c8f94`，以保持插件与 WP 管理环境一致。
- **调整（统一现有分散值）**：将当前内联颜色/边框/按钮状态收敛为语义角色；状态色统一为文字/背景成对 Token；阴影、圆角、焦点环、间距只保留有限尺度。
- **新增**：Surface-first 层次、状态语义色组、功能边框例外、Z-index 层级、表格高度变量与 Motion Token；均只作用于插件后台作用域，已用于本轮实现，真实 WordPress 站点复核后固化。

### 2.1 语义颜色

| 语义角色 | CSS Token | 建议值 | 用途与说明 | 对比度/状态 |
| --- | --- | --- | --- | --- |
| 页面背景 | `--wpa-bg-page` | `#f0f0f1` | 插件页面内容区背景，衔接 WP 后台 | 中性结构 |
| 主表面 | `--wpa-surface` | `#ffffff` | 主工作区、面板、表格外表面 | 文本对比见下 |
| 次级表面 | `--wpa-surface-muted` | `#f6f7f7` | 内嵌信息块、筛选栏、表头、摘要项 | 不靠边框分组 |
| 悬停表面 | `--wpa-surface-hover` | `#f0f6fc` | 行/列表项/菜单项 hover | 与主表面可区分 |
| 选中表面 | `--wpa-primary-tint` | `#eaf3fb` | 当前行、当前章节、选中/展开态 | 主色强调浅底 |
| 主要文本 | `--wpa-text` | `#1d2327` | 标题、正文、表格主值 | 对白 15.89:1 |
| 次要文本 | `--wpa-text-secondary` | `#50575e` | 说明、表头、次级信息 | 对白 7.33:1 |
| 辅助文本 | `--wpa-text-muted` | `#646970` | 时间、提示、元信息 | 对白 5.53:1；对 `#f6f7f7` 5.15:1 |
| 功能边界线 | `--wpa-border-control` | `#8c8f94` | 输入框/Select 必要边界 | 对白 3.24:1 |
| 轻分隔线 | `--wpa-border-subtle` | `#dcdcde` | 密集表格行分隔、必要的功能分隔 | 仅功能用途 |
| 主操作 | `--wpa-primary` | `#2271b1` | 主按钮、当前焦点、链接 | 白字对比 5.17:1 |
| 主操作悬停 | `--wpa-primary-hover` | `#135e96` | 主按钮 hover | 白字对比 6.84:1 |
| 主操作按下 | `--wpa-primary-active` | `#0a4b78` | 主按钮 active/pressed | 深色状态 |
| 成功 | `--wpa-success` / `--wpa-success-bg` | `#146c43` / `#edf7f0` | 已发布、已完成、成功提示 | 对比 5.89:1 |
| 警告 | `--wpa-warning` / `--wpa-warning-bg` | `#8a4f00` / `#fff8e5` | 已暂停、需注意、警告提示 | 对比 6.19:1 |
| 错误 | `--wpa-error` / `--wpa-error-bg` | `#b32d2e` / `#fcf0f1` | 失败、错误、危险操作文字 | 对比 5.67:1 |
| 信息 | `--wpa-info` / `--wpa-info-bg` | `#135e96` / `#eaf3fb` | 进行中、提示信息、选中文本 | 对比 6.10:1 |
| 焦点环 | `--wpa-focus` | `#2271b1` | 所有 :focus-visible 焦点环 | 对白 5.17:1 |
| 遮罩 | `--wpa-overlay` | `rgba(29, 35, 39, 0.45)` | Dialog/Drawer 背景遮罩 | 不承载正文 |

颜色使用规则：

- 中性色承担主要界面结构；强调色只用于主操作、当前/选中态和必要的交互焦点，不用于普通标签、装饰图标或普通链接堆砌。
- 状态色必须搭配文字标签和 Font Awesome 图标，不能只靠颜色表达。
- 失败/错误操作使用错误色；删除、清空等危险动作采用浅错误底 + 错误文字，不使用大面积红色实底。
- 文本链接使用主操作蓝色，正文中的内联链接保持可识别（下划线或清晰交互态），不在同一区域混用多种蓝色。

### 2.2 Typography

- 字体栈：`-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif`（沿用 WordPress 后台系统字体）。
- 等宽字体：`ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace`，用于日志原文、代码示例、Prompt 片段。

| 层级 | 建议 Token/尺寸 | 字重与行高 | Tailwind 示意 | 用途 |
| --- | --- | --- | --- | --- |
| 页面标题 H1 | 24px | 600 / 32px | `text-2xl font-semibold leading-8` | 页面唯一主标题 |
| 区块标题 H2 | 18px | 600 / 26px | `text-lg font-semibold leading-7` | 页面主区块/表单分区 |
| 子标题 H3 | 16px | 600 / 24px | `text-base font-semibold leading-6` | 面板内分组/卡片标题 |
| 正文 | 14px | 400 / 24px | `text-sm leading-6` | 说明、正文、表单值 |
| 紧凑正文/表格 | 14px | 400 / 22px | `text-sm leading-6` | 数据表、列表行 |
| 标签/字段名 | 14px | 600 / 20px | `text-sm font-semibold leading-5` | 表单标签、筛选标签 |
| 辅助说明/元信息 | 12px | 400 / 18px | `text-xs leading-5` | 时间、提示、编号、辅助说明 |
| 数字/统计 | 14–20px | 500–600 / 1.3 | `tabular-nums` + 对应字号 | 任务数、进度、时间、计数 |
| 代码/日志原文 | 12–13px | 400 / 1.6 | `font-mono text-xs leading-5` | 原始日志、代码、变量名 |

排版规则：

- 每个页面仅一个 H1；H2/H3 按内容层级递增，不跳级。
- 长文本（Prompt、网站介绍、日志原文）使用可读行高与最大宽度；不把长文本压成小字。
- 中英文、数字混排使用系统字体回退；时间、数量、百分比统一 `tabular-nums`。
- 不使用全大写英文字母作为中文界面标题装饰；短标签也优先使用自然中文。

### 2.3 Spacing 与密度

使用 4px 基准的 Tailwind 标准间距：`1=4px`、`2=8px`、`3=12px`、`4=16px`、`5=20px`、`6=24px`、`8=32px`、`10=40px`、`12=48px`、`16=64px`。

| 场景 | 桌面 | 平板 | 手机 |
| --- | --- | --- | --- |
| 页面内边距 | 24–32px（`p-6`） | 20–24px（`p-5`） | 16px（`p-4`） |
| 区块垂直间距 | 24–32px（`space-y-6/8`） | 20–24px | 16–20px |
| 面板内边距 | 20–24px（`p-5/6`） | 16–20px | 16px |
| 表单字段间距 | 16–20px（`space-y-4/5`） | 16px | 12–16px |
| 表格行内边距 | 8–12px 垂直（行高约 44–48px） | 8–10px | 行块 12–16px |
| 紧凑控件间距 | 8–12px（`gap-2/3`） | 8–12px | 8–12px |
| 主按钮/输入高度 | 36–40px（`min-h-9/10`） | 40px | 推荐 44px（触控） |

密度原则：表格与列表保持后台紧凑但可读；不通过缩小字号来塞内容，不把每个字段做成一张独立卡片。

### 2.4 Radius、Surface、Shadow 与 Z-index

| Token | 建议值 | 用途 |
| --- | --- | --- |
| `--wpa-radius-control` | `4px` | 按钮、输入框、Select、小型控件 |
| `--wpa-radius-inner` | `8px` | 内嵌信息块、日志详情、筛选块 |
| `--wpa-radius-surface` | `10px` | 主面板、数据表容器、Dialog/Drawer 表面 |
| `--wpa-radius-pill` | `999px` | 状态徽章、进度条轨道 |
| `--wpa-shadow-xs` | `0 1px 2px rgba(16, 24, 40, 0.05)` | 轻量控件/按钮静止态 |
| `--wpa-shadow-sm` | `0 2px 6px rgba(16, 24, 40, 0.08)` | 主面板、控制台表面 |
| `--wpa-shadow-md` | `0 10px 24px rgba(16, 24, 40, 0.14)` | Dropdown、Dialog、Drawer、Toast |
| `--wpa-shadow-focus` | `0 0 0 2px #fff, 0 0 0 4px #2271b1` | 焦点环等效兜底 |
| `z-sticky` | `20` | 页内 sticky 保存栏/章节导航，位于 WP admin bar 之下 |
| `z-dropdown` | `30` | 菜单、Popover、列显隐 |
| `z-modal` | `50` | Dialog、Drawer 遮罩与内容 |
| `z-toast` | `60` | Toast 通知，不遮挡 WP 顶栏 |

Surface-first 层级：

1. 页面背景：`--wpa-bg-page`。
2. 主面板/工作区：`--wpa-surface` + `rounded-[var(--wpa-radius-surface)] shadow-[var(--wpa-shadow-sm)]`。
3. 内嵌分组：`--wpa-surface-muted` + `rounded-[var(--wpa-radius-inner)]`，不使用独立白卡片堆叠。
4. hover/选中/展开：`--wpa-surface-hover` / `--wpa-primary-tint`，必要时叠加轻阴影；不能只改变边框颜色。
5. 浮层：`--wpa-surface` + `shadow-[var(--wpa-shadow-md)]` + 遮罩；不默认给每个浮层加装饰边框。

功能性边框例外（允许保留）：

- 输入框、Textarea、Select、Checkbox/Radio/Switch 的可识别边界：使用 1px `--wpa-border-control` 或等效内阴影，确保非文本对比度 ≥ 3:1。
- 密集数据表格的行/列对齐细线：使用 1px `--wpa-border-subtle`，仅保留必要方向（优先水平行线），不在表格外再叠一层卡片边框。
- 焦点可见：统一 2px `--wpa-focus` 焦点环 + 2px offset；移除装饰边框不得移除焦点环。
- 高对比模式/forced-colors：依赖系统颜色和轮廓，保留必要实线边界。
- 其他面板、按钮、Tab、Accordion、日志块、状态徽章默认不加装饰边框，用背景层次、间距、圆角和阴影表达层级。

### 2.5 动效 Token

动效详细规格见 [03-motion-spec.md](03-motion-spec.md)，本节定义初始 Token：

| Token | 建议值 | 用途 |
| --- | --- | --- |
| `--wpa-duration-press` | `100ms` | 按钮按下、开关状态 |
| `--wpa-duration-fast` | `140ms` | 菜单/Tooltip 退出、Toast 退出 |
| `--wpa-duration-base` | `180–220ms` | 菜单/Toast/Dialog 进入、Accordion 展开 |
| `--wpa-duration-slow` | `280ms` | 复杂布局/较大 Drawer 过渡（少量使用） |
| `--wpa-ease-enter` | `cubic-bezier(0.22, 1, 0.36, 1)` | 进入、展开、Toast/Popover |
| `--wpa-ease-exit` | `cubic-bezier(0.4, 0, 1, 1)` | 退出、关闭、折叠 |
| `--wpa-ease-standard` | `cubic-bezier(0.2, 0, 0, 1)` | 状态/布局切换 |

## 3. 页面视觉参数与强调色分配

### 3.1 通用页面容器

- 数据页（任务列表、生成结果、运行日志）：`w-full max-w-screen-2xl mx-auto space-y-6`；保持足够宽度承载表格。
- 表单设置页（任务编辑、指令模板）：`w-full max-w-6xl mx-auto`；桌面内部采用 12 列栅格，导航约 3 列、表单约 9 列。
- API 配置：`max-w-3xl mx-auto`，单列设置表面。
- 使用教程：`max-w-6xl mx-auto`；桌面左侧目录约 1/4，阅读正文约 3/4 且正文宽度受控。
- 更新页：作用域内 `max-w-5xl mx-auto` 兼容容器，沿用现有内容结构。

### 3.2 页面级视觉参数

| 页面 | 主表面/面板 | 重点尺寸与布局 | 强调色板块（≤2）及理由 |
| --- | --- | --- | --- |
| 任务管理列表 | 页面标题区 + 单个摘要条 + 任务表表面 | 摘要条内部 4 个紧凑状态项，不拆成 4 张卡片；任务表行高 44–48px；操作列右对齐 | ① 标题“添加新任务”主按钮；② 每行“查看结果”主操作。理由：创建与进入结果是最常用决策路径；状态徽章使用语义色而不是强调色装饰 |
| 任务新建/编辑 | 一个主表单表面 + 内嵌分组块 + 固定保存栏 | 12 列栅格（导航 3 / 表单 9）；分区垂直间距 24–32px；输入单行 40px，高文本区可拉伸 | ① 固定保存栏“保存任务”主按钮；② 当前章节导航项使用 primary-tint 选中表面（交互状态，不作为装饰）。理由：长表单随时保存与定位是核心效率 |
| 生成结果与控制台 | 控制台表面 + 筛选栏 + Tabulator 表面 + 行编辑 Drawer/展开区 | 控制台可两行排列；表格容器高度 `clamp(360px, 58vh, 680px)`（本地模板已实测，真实 WP 站点复核）；核心列最小宽度明确 | ① 顶部当前任务控制台作为单一强调区域，容纳生成/发布主操作；② 不额外使用强调色装饰表格/徽章。理由：运行控制是首屏第一任务，结果表保持中性以便读数据 |
| 指令模板列表/编辑 | 模板表表面；编辑页主表单表面 + 固定保存栏 | 桌面 3:9 分栏；GEO 高级规则使用内嵌 muted 表面；长文本区按内容增长 | ① “保存更改/创建模板”主按钮；② 当前章节导航选中表面。理由：避免长规则页面被多个强调色分散 |
| API 配置 | 单个设置表面（`rounded-xl bg-white p-5 shadow-sm`） | 字段最大宽度约 36–40rem；说明文字位于字段下方；保存按钮底部 | ① “保存配置”主按钮；② “已配置/未配置”为语义状态，不使用强调色。理由：页面只有一个核心任务 |
| 运行日志 | 控制/过滤表面 + 日志列表表面 | 过滤 chips 可换行；日志行元信息列固定最小宽，正文自适应；原始详情使用 muted 内嵌块 | ① 日志控制区的实时状态/开关作为操作强调区域；② 错误行使用语义 error 背景与图标，不使用主色。理由：日志以扫描和异常识别为主 |
| 使用教程 | 阅读区 + 目录区 | 目录宽度约 14rem；正文限制行宽；步骤块/代码块使用 muted 内嵌表面 | ① 快速开始主链接/步骤区域作为唯一强调区域；② 其他为中性阅读内容。理由：引导新用户完成配置路径优先 |
| 在线更新页 | 兼容容器 + 现有更新信息 | 不改变通用组件内部结构；状态/版本信息按响应式堆叠 | 0–1 个强调板块；沿用现有语义状态。理由：兼容优先，避免与 WP 更新 UI 竞争 |

### 3.3 高级布局分配

- 本后台改版**不采用**叠层、错位、出血、偏斜、大面积装饰性背景等高级布局：后台规范以任务效率与信息一致性优先，页面应采用标准 Data Workspace、Settings Layout、Reading Layout。
- 任务/模板编辑的 3:9 桌面分栏属于标准后台设置布局；结果页的“控制台 + 表格 + Drawer”属于标准 Data Workspace，不计为装饰性高级布局。
- 若真实 WordPress 站点复核显示页面过于平淡，优先通过提升排版层级、间距和 Table/Preview 信息清晰度解决，不擅自加入装饰性高级布局。

## 4. 关键组件规格与 Tailwind 示意

以下类名为建议示意；实际实现以 Tailwind CSS v4 浏览器构建 + 作用域 CSS 变量为主，禁止动态拼接类名。Tailwind 标准尺度优先用于布局、间距、字号和响应式；语义色/阴影/圆角使用 `var(--wpa-*)`。

### 4.1 PageHeader

- 结构：标题 H1 + 简短说明 + 页面主操作（可选）+ 次要操作（可选）。
- 桌面：标题/说明左对齐，操作右对齐；窄屏纵向排列，主操作优先。
- Tailwind 示意：`flex flex-col gap-3 md:flex-row md:items-start md:justify-between`；标题 `text-2xl font-semibold leading-8 text-[var(--wpa-text)]`；说明 `max-w-3xl text-sm leading-6 text-[var(--wpa-text-secondary)]`。

### 4.2 Button

| 变体 | 用途 | 基础样式示意 | 说明 |
| --- | --- | --- | --- |
| Primary | 页面/表单唯一主操作 | `inline-flex min-h-9 items-center justify-center gap-2 rounded-[var(--wpa-radius-control)] bg-[var(--wpa-primary)] px-3.5 py-2 text-sm font-semibold text-white shadow-[var(--wpa-shadow-xs)] hover:bg-[var(--wpa-primary-hover)] active:bg-[var(--wpa-primary-active)] disabled:cursor-not-allowed disabled:opacity-50` | 不使用边框；加载时显示 spinner + 文字并禁用重复提交 |
| Secondary | 次要操作/取消 | `inline-flex min-h-9 items-center justify-center gap-2 rounded-[var(--wpa-radius-control)] bg-[var(--wpa-surface-muted)] px-3.5 py-2 text-sm font-semibold text-[var(--wpa-text)] shadow-[var(--wpa-shadow-xs)] hover:bg-[var(--wpa-surface-hover)]` | 浅底深字，不用描边按钮 |
| Ghost/Text | 返回、更多、弱操作 | `inline-flex min-h-9 items-center gap-2 rounded-[var(--wpa-radius-control)] px-2.5 py-2 text-sm font-medium text-[var(--wpa-primary)] hover:bg-[var(--wpa-primary-tint)]` | 仍需完整 hover/focus 状态 |
| Danger | 删除/清空等危险操作 | `inline-flex min-h-9 items-center gap-2 rounded-[var(--wpa-radius-control)] bg-[var(--wpa-error-bg)] px-3 py-2 text-sm font-semibold text-[var(--wpa-error)] hover:bg-[#f9e1e3]` | 需确认；危险不等于大面积红色实底 |
| Icon-only | 更多、关闭、折叠等 | `inline-flex min-h-9 min-w-9 items-center justify-center rounded-[var(--wpa-radius-control)] text-[var(--wpa-text-secondary)] hover:bg-[var(--wpa-surface-hover)]` | 必须有 `aria-label` 或 `title`；移动端目标 ≥44px |

按钮状态必须完整：default、hover、active/pressed、focus-visible、disabled；异步操作增加 loading、success/error 反馈。按钮内图标与文字间距 8px；图标 `aria-hidden="true"`（仅图标按钮除外）。

### 4.3 Link / Navigation

- 页面内导航（WP 子菜单）保持 WP 原生当前态。
- 插件内容中的链接：使用主色/可识别 hover；正文内联链接保持下划线，避免只靠颜色区分。
- 页内目录/TOC：无边框，当前项使用 `bg-[var(--wpa-primary-tint)] text-[var(--wpa-primary)] rounded-lg font-semibold`；hover 使用 `bg-[var(--wpa-surface-hover)]`。

### 4.4 Form Controls（Input / Textarea / Select / Checkbox / Radio）

- 标签：`block text-sm font-semibold text-[var(--wpa-text)]`；可选必填标记使用文字而非仅颜色。
- 输入框：`min-h-10 w-full rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm text-[var(--wpa-text)] placeholder:text-[var(--wpa-text-muted)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-1 disabled:bg-[var(--wpa-surface-muted)]`。
- Textarea：`min-h-24 w-full resize-y rounded-[var(--wpa-radius-control)] border border-[var(--wpa-border-control)] bg-white px-3 py-2 text-sm leading-6 ...`。
- Select：与 Input 同高、边界与焦点；下拉原生控件保留键盘可用性，避免自研复杂 Select。
- 说明/帮助文字：`mt-1.5 text-xs leading-5 text-[var(--wpa-text-muted)]`；错误文字带错误图标 + 文字，不仅变红。
- Checkbox/Radio：视觉尺寸约 20px，label 包裹至少 28px 高点击区（推荐桌面 ≥28px、移动 ≥44px）；选中/未选中/禁用/焦点状态完整。
- 表单分组：用间距 + 内嵌 muted 表面分组，不重复叠卡片边框；字段最大宽度受控。

### 4.5 Switch

- 用法：详细日志开关、任务暂停开关。
- 形状：`h-6 w-11 rounded-full`，关闭轨道使用 `--wpa-border-control`，开启使用 `--wpa-primary`；滑块白色并带轻阴影。
- 标签始终可见（开启/关闭或对象名称），状态不能只靠颜色；focus-visible 使用统一焦点环；禁用/加载状态保留清晰可读标签。

### 4.6 Tabs / SectionNav / Accordion

- 任务/模板编辑的 SectionNav：桌面左侧垂直导航；选中项 primary-tint + 主色文字 + 左侧/内部反白；无装饰边框。
- 移动端：顶部横向可滚动条目或 Accordion；当前项清晰可见。
- Accordion 头部：`bg-[var(--wpa-surface-muted)]`/透明 hover 表面、左侧标题 + 右侧 FA chevron；展开状态与图标旋转同步；展开/收起功能、键盘 Enter/Space、aria-expanded 属于 P0，平滑高度动画属于 P1。
- Tabs 仅用于同一对象并列视图（若实现阶段需要），不隐藏必须同时比较的信息；当前页签用背景反白而非仅下划线。

### 4.7 Dropdown / Menu / Tooltip

- 菜单：`rounded-[var(--wpa-radius-inner)] bg-white p-1.5 shadow-[var(--wpa-shadow-md)]`；菜单项 min-h-9，hover 使用 `--wpa-surface-hover`，危险项使用错误色/错误浅底。
- 触发按钮必须有明确标签；菜单项使用真实 button/a；Esc 关闭、方向键/Tab 可达、关闭后焦点回到触发元素。
- Tooltip：仅在图标按钮或术语说明需要时使用；文字不可成为唯一关键信息；延后显示（建议 200–300ms）并经浏览器复核。

### 4.8 StatusBadge / InlineAlert / Toast

- StatusBadge：`inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold`；使用语义文字与浅色背景 + FA 图标，无边框。
  - 进行中/信息：info 色系；已暂停/需注意：warning；错误/失败：error；成功/已发布：success；已结束/未发布：中性 muted。
- InlineAlert：左图标 + 标题/说明 + 可选操作；背景使用对应语义浅底，无装饰边框；错误/警告不能只靠颜色。
- Toast：桌面右下角或内容区右下方，移动端底部/顶部安全位置；白色/语义浅底表面 + 图标 + 文本 + 关闭按钮；成功可自动消失（约 5 秒），错误保留到用户关闭或重试；不得遮挡主操作或 WP 顶栏。

### 4.9 Surface / Panel / SummaryStrip

- 面板：`rounded-[var(--wpa-radius-surface)] bg-white p-5 shadow-[var(--wpa-shadow-sm)]`（桌面可 `p-6`，移动 `p-4`）；默认无装饰 border。
- 内嵌块：`rounded-[var(--wpa-radius-inner)] bg-[var(--wpa-surface-muted)] p-4`；不嵌套多层白卡片。
- 任务摘要条：单个表面内使用 `grid grid-cols-2 gap-3 lg:grid-cols-4`；每项为 muted 内嵌块，数值使用 `text-lg font-semibold tabular-nums`，标签使用 `text-xs text-[var(--wpa-text-muted)]`。
- 列表行：默认透明或 muted 行块 + hover/选中背景反白，不默认叠 divide-y + border。

### 4.10 FilterBar / 批量操作

- 结构：`flex flex-wrap items-end gap-3`；每个筛选控件带 label 或可识别 aria-label；批量操作与普通筛选在视觉上分组（间距或 muted 内嵌块），避免误触。
- 不使用多余卡片；筛选栏在主表格上方，随视口换行；移动端按“主要筛选 → 更多筛选/批量操作”顺序堆叠。

### 4.11 数据表（小表 + Tabulator）

**语义化小表（任务列表、模板列表等）**

- 外层：`overflow-hidden rounded-[var(--wpa-radius-surface)] bg-white shadow-[var(--wpa-shadow-sm)]`；表格内部保留必要 1px 水平分隔线，不做外框叠边框。
- 表头：`bg-[var(--wpa-surface-muted)] text-xs font-semibold text-[var(--wpa-text-secondary)]`；行高约 44–48px；数字/时间右对齐并使用 `tabular-nums whitespace-nowrap`。
- 行 hover：`bg-[var(--wpa-surface-hover)]`；选中：`bg-[var(--wpa-primary-tint)]`；行内操作使用真实 button/a，focus-visible 清晰。

**Tabulator（仅“生成结果”页）**

- 容器：`rounded-[var(--wpa-radius-surface)] bg-white shadow-[var(--wpa-shadow-sm)] overflow-hidden`；高度变量 `--wpa-results-table-height: clamp(360px, 58vh, 680px)`（本地模板已实测，真实 WP 站点复核）。
- 表头/行/分页：表头用 muted 表面 + 12–14px 字重 600；行 hover/selected 使用上述表面色；分页/列显隐/批量选择使用统一控件样式。
- Tabulator 生成 DOM 的内部样式只能写在 `.wp-ai-admin .wpa-results-table` 作用域内，不写全局选择器；只加载一个主题 CSS。
- 数据/安全：单元格渲染必须转义 HTML；不把未转义接口数据直接写入单元格 HTML；不新增后端筛选/排序字段，只映射现有白名单参数。

### 4.12 Pagination / ProgressBar

- 分页：数字按钮使用 secondary/ghost 样式；当前页使用 primary-tint 选中态 + 文字；上一页/下一页在边界处禁用；移动端保持足够触控面积。
- 进度条：轨道 `h-2 rounded-full bg-[var(--wpa-surface-muted)]`，填充 `bg-[var(--wpa-primary)]`；宽度变化使用 200ms linear（连续进度映射），同时显示百分比/状态文字；带 `role="progressbar"`、aria-valuemin/max/now（P0）。

### 4.13 Dialog / Drawer / ExpandableRow

- Dialog：确认删除/清空/批量操作；`w-[min(100%-2rem,28rem)] rounded-[var(--wpa-radius-surface)] bg-white p-6 shadow-[var(--wpa-shadow-md)]`；标题/说明/取消/确认；遮罩使用 `--wpa-overlay`。
- Drawer：结果行编辑在桌面右侧抽屉（宽度约 28–32rem），移动端底部/全屏堆叠；保留字段名和现有保存/删除行为。
- ExpandableRow：替代备选，展开区使用 muted 内嵌块；核心列保持可见。
- P0：打开/关闭、焦点陷阱、Esc 关闭、关闭后焦点返回触发元素、正确 aria 属性；P1：淡入淡出/轻微位移；P2：Spring/复杂空间过渡不采用。

### 4.14 LogRow / EmptyState / Tutorial TOC

- LogRow：时间 `font-mono text-xs tabular-nums text-[var(--wpa-text-secondary)]`，级别/模块使用文字徽章，摘要正文 `text-sm`；错误行使用 `--wpa-error-bg` 语义底色 + 图标；展开原始行使用 muted 内嵌块 + 等宽字体。
- EmptyState：图标 + 标题 + 1–2 句说明 + 主操作（可选）；放在 muted 表面中，不使用大插画；说明当前状态与下一步。
- Tutorial TOC：目录项无边框，当前/悬停使用选中/hover 表面；窄屏折叠为顶部锚点条；正文行宽受控，代码/宏变量使用代码块样式。

### 4.15 图表规格

本次页面不包含数据图表或可视化需求（任务摘要条是数字标签，不构成图表），因此图表规格**不适用**；不引入图表库，不添加无意义图表或装饰性动画。

## 5. 交互状态规格（组件 × 状态矩阵）

下表覆盖本项目实际存在或明确不存在的组件。P0 基础状态必须实现；P1/P2 见 [03-motion-spec.md](03-motion-spec.md)。

| 组件 | Default | Hover | Active/Pressed | Focus-visible | Disabled | Loading | Success / Error | 备注 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Button | 主/次/危险变体基础样式 | 背景/文字色阶变化，不用仅边框变化 | 更深背景/轻微 press 反馈 | 2px 主色焦点环 + offset | opacity/禁用样式，不可点击 | spinner + 文案 + aria-busy + 防重复 | 复用 Toast/InlineAlert 反馈成功/失败 | 实际按钮均覆盖 |
| Link / Navigation | 主色/中性链接，当前项可识别 | 表面/下划线/颜色反馈 | 按下表面反馈 | 焦点环，不清除键盘导航 | 不可点击时标记禁用语义 | 不适用（无异步链接按钮） | 不适用 | WP 子菜单为原生当前态 |
| Input / Textarea / Select | 白底、功能边界、标签 | hover 边界/表面微调 | 自按下状态 | 焦点环 + 控件边界保持 | muted 背景、不可编辑 | 表单提交时只禁用提交，不锁死字段 | 错误文案 + 图标，保存成功用通知 | 不把清理函数当作唯一验证 |
| Checkbox / Radio | 未选中/选中、label | hover 点击区域表面 | 按下反馈 | 焦点环 + 可见状态 | 禁用态可辨识 | 不适用 | 不适用 | 视觉控件约 20px，label 命中区 ≥28px/移动 44px |
| Switch | 关闭/开启、文字状态 | hover 轨道/标签 | 按下反馈 | 焦点环 | 禁用态 + 说明 | 日志开关请求中显示 busy/禁用 | 成功/失败用行内状态或 Toast | 用于日志开关、任务暂停 |
| Tabs / SectionNav | 当前项/非当前项 | 非当前项 hover 表面 | 按下状态 | 当前项与焦点均清晰 | 不适用（本项目无禁用章节） | 不适用 | 不适用 | 只表达当前章节，不隐藏主内容 |
| Accordion | 折叠/展开 + aria-expanded | 头部 hover 表面 | 按下反馈 | 焦点环 + Enter/Space 可用 | 不适用（本项目无禁用 Accordion） | 不适用 | 不适用 | 展开/收起 P0；平滑高度 P1 |
| Dropdown / Menu | 关闭态 + 触发器 | 触发器/菜单项 hover | 按下反馈 | 焦点环、键盘可达、Esc 关闭 | 禁用项不响应 | 菜单内操作进行中禁用 | 成功/失败通过 Toast/InlineAlert | 触发后焦点管理 P0 |
| Table Row | 默认行表面 | hover 背景反白 | 按压/选中行 | 行内操作焦点环 | 不适用（结果表无禁用行） | 表格加载遮罩/空态 | 修改/删除成功/失败反馈 | 选中状态不只靠颜色 |
| Pagination | 当前页/总页数 | 页码 hover 表面 | 按下反馈 | 焦点环 | 首末页按钮禁用 | 不适用 | 不适用 | 当前页与总数必须清楚 |
| ProgressBar | 0%/当前进度 + 文本 | 不适用 | 不适用 | 不适用（非交互） | 不适用 | 运行中显示确定进度/状态 | 失败时显示错误文本 | 使用线性宽度变化，带 aria 属性 |
| Dialog / Drawer | 打开/关闭、标题/说明、取消/确认 | 按钮/遮罩交互 | 按钮按下反馈 | 焦点陷阱、Esc、焦点返回 | 操作进行中禁用重复提交 | 确认/保存中显示 loading | 成功关闭 + Toast；错误保留对话框/提示 | 键盘与焦点管理 P0；位移/淡入 P1 |
| Toast / InlineAlert | 出现/关闭按钮 | 关闭按钮 hover | 按下反馈 | 关闭按钮焦点环 | 不适用 | 不适用 | 语义图标 + 文字 + 成功/错误状态 | 成功可自动消失；错误可关闭/重试 |
| StatusBadge | 语义底色 + 图标 + 文字 | 不适用 | 不适用 | 不适用（非交互） | 不适用 | 不适用 | 各语义状态由图标 + 文本区分 | 不把颜色作为唯一信息 |
| LogRow | 结构化行 + 时间/级别/模块/摘要 | 行 hover 表面 | 展开/收起 | 展开按钮焦点环 | 不适用 | 轮询/拉取状态显示 | 拉取失败保留原内容 + 行内错误 | 详情展开 P0/P2 细节按实际 |
| Tutorial TOC | 目录项/当前锚点 | hover 表面 | 按下反馈 | 键盘焦点环 | 不适用 | 不适用 | 不适用 | 静态阅读页 |

不适用组件说明：

- 图表、图表 Tooltip/Crosshair/Zoom/Drill-down：不适用（本次无图表需求）。
- 文件上传、富文本编辑器、Carousel：本次页面无该组件（特色图片使用 WordPress 媒体库，不新建 UI 组件）。
- CommandMenu、Masonry、地图等：不在范围，不引入。

## 6. 响应式与无障碍规格

### 6.1 视口与断点

- 设计验收视口：1920、1440、1366、1024、768、390；参考 Tailwind 断点：mobile <768、tablet 768–1023、desktop ≥1024。
- WordPress 后台自身在 782px 附近折叠侧边菜单；插件页面测试需覆盖 768/782/1024 附近，确保不与 WP 后台响应式行为冲突。
- 数据表横向滚动容器必须设置相对定位与 `overflow-x-auto`；验收时检查插件内容区及 `document.documentElement` 无横向溢出。

### 6.2 响应式参数

| 页面 | 桌面（≥1024） | 平板（768–1023） | 手机（<768，含 390） |
| --- | --- | --- | --- |
| 任务管理列表 | 全表列 + 固定主操作；摘要条 4 列 | 保留任务/状态/频率/主操作，次要列可隐藏，表内横向滚动 | 任务行重排为多行列表块；摘要 2×2；次要操作进“更多”；目标高度 ≥44px |
| 任务新建/编辑 | 3:9 两栏，左侧 sticky 章节导航 + 底部固定保存栏 | 导航折叠顶部横向章节条，表单全宽，保存栏固定 | 单列 Accordion，保存栏底部固定；高级设置默认折叠 |
| 生成结果 | 控制台一行/两行 + 全宽结果表 + 行编辑 Drawer | 控制台换行，FilterBar 换行，表格内部横向滚动 | 控制按钮纵向分组；核心列优先/横向滚动；行编辑展开或底部 Drawer |
| 指令模板 | 3:9 章节导航 + 表单；GEO 高级折叠/展开 | 导航顶部 Tabs，表单全宽 | 单列 Accordion；保存栏底部固定 |
| API 配置 | 单列设置表面最大约 768px | 单列，缩小页面内边距 | 单列全宽，保存按钮易触达 |
| 运行日志 | 元信息与摘要列式扫描；过滤单行/换行 | 过滤换行；日志行保留清晰列顺序 | 元信息与摘要纵向排列；展开详情全宽；触控 ≥44px |
| 使用教程 | 左侧目录 + 右侧正文 | 目录顶部/折叠，正文全宽 | 目录折叠锚点，正文单列，代码块横向滚动容器 |
| 更新页 | 现有内容并列/单列兼容 | 版本状态纵向堆叠 | 全宽堆叠，无新增控件 |

### 6.3 WCAG 2.2 AA 与无障碍

- 对比度：普通文本 ≥4.5:1，大文本 ≥3:1，非文本控件/焦点 ≥3:1。本规格主要配色计算值已在 §2.1 记录；真实 WordPress 站点复核时需通过浏览器计算实际渲染颜色（支持 `oklch()`/CSS Color 4）。
- 键盘：所有按钮/链接/表单控件/折叠/菜单/对话框可键盘访问；不依赖 hover 完成关键操作；Esc 关闭浮层；Tab 顺序符合视觉顺序；焦点可见不丢失。
- 焦点：统一 `focus-visible:ring-2 focus-visible:ring-[var(--wpa-focus)] focus-visible:ring-offset-2`；删除装饰边框后仍保持清晰焦点环。
- 跳跃导航：每个插件页面首屏提供“跳到主内容”链接，聚焦时真实可见（高度 ≥40px、padding、背景和焦点环），不依赖不可见/重置样式；目标为页面主工作区。
- 触控目标：最低 24×24 CSS px；主要/移动操作推荐 44×44px；表格行内文字操作 `inline-flex min-h-7 items-center`；Checkbox/Radio 用 label 或外层扩大命中区。
- 屏幕阅读器：表单 label 关联；图标按钮 `aria-label`/title；装饰图标 `aria-hidden="true"`；状态/Toast 使用适当 `aria-live`；Dialog/Drawer 使用正确角色与焦点管理；进度条使用 role/aria-valuenow。
- 状态表达：状态/错误/选中必须文字+图标/形状或语义标签，不以颜色为唯一信息。
- 动效：遵循 `prefers-reduced-motion: reduce`；非必要位移/缩放/平滑高度/背景过渡关闭或缩短至近似即时；功能状态仍立即显示。
- 明暗主题：本次不交付 Dark 主题；所有颜色通过语义 Token 管理，若未来支持暗色需另行设计与验收。

## 7. 规范验证点与验证状态

详见 [03-validation.md](03-validation.md)。用户已确认 HF-v1.0 的 Token、组件、响应式与无障碍规格；实现已完成临时模板浏览器回归，Tailwind 与 WordPress 后台隔离、Tabulator 高度、sticky 偏移和实际对比度仍须在真实 WordPress 后台复核。
