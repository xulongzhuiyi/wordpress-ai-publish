# 阶段 00：任务分析与技术审查

> 状态：只读审查完成；用户已确认范围与技术栈。
> 日期：2026-12-26
> 对应模型：腾讯知识库 Developer-Resources 的网页开发标准规范、后台管理 UI 设计规范、阶段 00 任务书与验收标准。

## 1. 项目技术审查报告

### 1.1 当前技术栈与依赖检测

| 项目 | 现状 | 证据 | 结论 |
| --- | --- | --- | --- |
| 项目类型 | WordPress 插件，PHP 服务端渲染 + 原生 JavaScript/CSS | `wordpress-ai-publish.php`、`includes/*.php` | 已使用 |
| WordPress / PHP | 最低 WordPress 6.0、PHP 7.4 | 插件头与 `README.txt` | 已使用 |
| CSS | WordPress 后台样式 + 项目 `admin.css`（约 89 行） | `admin.css` | 已使用；无 Tailwind |
| Tailwind CSS | 未使用；无 v3/v4 配置、无构建入口 | 仓库内未检测到 `tailwind` 配置或依赖 | 未使用；本次经批准新增 |
| Alpine.js | 未使用；无 `x-data` 等现有用法 | `admin.js` 为 jQuery + 原生 JS | 未使用；本次经批准新增 |
| Font Awesome | 未使用；当前使用 WordPress Dashicons 与少量 Emoji | `includes/admin-menu.php`、`admin.css` | 未使用；本次经批准新增 Free v7 |
| 表格 JS | 未使用 Tabulator / DataTables / AG Grid；表格由 PHP 输出 + jQuery 手写分页/排序/批量操作 | `includes/admin-menu.php`、`admin.js` | 未使用；本次经批准仅“生成结果”表引入 Tabulator 6.3.0 |
| 前端框架 | 管理页无 React/Vue；Gutenberg 侧边栏使用 WordPress `wp.element` / `wp.components` | `assets/geo-sidebar.js` | 已使用（保留，不改） |
| 构建工具 | 无 Composer、npm、Vite 或 CSS 编译流程 | 仓库根目录文件 | 未使用；本次不新增构建流程 |
| 图表/动效库 | 未检测到图表库或动效库；当前仅有少量 CSS transition 与进度条 | `admin.css`、`assets/geo-sidebar.css` | 未使用 |

### 1.2 已确认新增技术栈与加载约束

用户已明确批准使用 Tailwind CSS v4、Alpine.js 3、Font Awesome Free v7、Tabulator 6.3.0，采用固定版本国内 CDN，Tabulator 仅用于“生成结果”表格。已核验的 CDN 地址如下：

| 库 | 固定版本与 CDN 地址 | 2026-12-26 可达性 |
| --- | --- | --- |
| Tailwind CSS 浏览器构建 | `https://registry.npmmirror.com/@tailwindcss/browser/4.3.3/files/dist/index.global.js` | HTTP 200 |
| Alpine.js 3 | `https://cdn.bootcdn.net/ajax/libs/alpinejs/3.14.1/cdn.min.js` | HTTP 200 |
| Font Awesome Free 7 | `https://cdn.bootcdn.net/ajax/libs/font-awesome/7.0.0/css/all.min.css` | HTTP 200 |
| Tabulator 6.3.0 CSS | `https://cdn.bootcdn.net/ajax/libs/tabulator/6.3.0/css/tabulator.min.css` | HTTP 200 |
| Tabulator 6.3.0 JS | `https://cdn.bootcdn.net/ajax/libs/tabulator/6.3.0/js/tabulator.min.js` | HTTP 200 |

加载约束：

- 只能通过 WordPress 的 `wp_enqueue_style()` / `wp_enqueue_script()` 在插件自己的后台页面加载，不得加载到站点前台、其他插件页面或 Gutenberg 编辑器。
- 版本文本必须固定到具体小版本，不使用 `@latest`。
- Tabulator 必须在 Alpine.js 初始化之前加载。
- 只加载一个 Tabulator 主题 CSS；表格内部适配 CSS 必须限定在表格容器内。
- Tailwind 浏览器构建可能向 WordPress 后台注入全局 reset/Preflight，这是本次最大的样式兼容风险；需在 Demo 和真实站点阶段验证，并将插件页面包裹在独立作用域内，出现冲突时先修复隔离问题并记录证据。
- 不修改 Gutenberg GEO 侧边栏的 `wp.element` / `wp.components` 实现。

### 1.3 页面、路由与现有 UI 问题

当前插件后台包含以下页面/区域：

1. 任务管理列表：`admin.php?page=wp-ai-publish`
2. 任务新建/编辑：`admin.php?page=wp-ai-publish&action=new|edit`
3. 生成结果与控制台：`admin.php?page=wp-ai-publish-results`
4. 指令模板列表/编辑：`admin.php?page=wp-ai-publish-prompt`
5. API 配置：`admin.php?page=wp-ai-publish-api`
6. 运行日志：`admin.php?page=wp-ai-publish-log`
7. 使用教程：`admin.php?page=wp-ai-publish-tutorial`
8. 在线更新页：由 `includes/auto-updater.php` 挂载到插件菜单下
9. Gutenberg GEO 侧边栏：文章编辑器内，由 `assets/geo-sidebar.js` 提供；本次明确排除。

当前 UI 主要问题（均有代码依据）：

- `includes/admin-menu.php`、`admin.js`、`assets/geo-sidebar.js` 中约 71 处内联 `style`，颜色、间距、边框和按钮状态分散，难以统一维护。
- `admin.css` 仅有约 89 行，且使用全局 `.nav-tab-wrapper` / `.nav-tab` 选择器；缺少页面作用域与语义化 Design Token。
- 任务表单为大段 `form-table`，高级 GEO 设置通过内联 `onclick` + jQuery `slideToggle()` 折叠；缺少分区导航、固定保存栏与统一的进度/错误反馈。
- “生成结果”使用 9 列表格，分页、排序、筛选、批量操作由手写 jQuery 管理；窄屏下缺少列优先级与明确的响应式策略。
- 运行日志以单个大 `textarea` 显示，过滤依赖页面刷新，缺少结构化时间/级别/模块/摘要和按条展开细节。
- 多处操作使用 `window.alert()` / `window.confirm()`，状态反馈分散；按钮颜色通过内联样式覆盖，未形成统一 Button / Badge / Surface 规范。
- 页面之间缺少统一的标题区、主操作位置、空状态、加载态和错误态表达；不符合后台规范的 Surface-first 少边框与信息层级要求。

### 1.4 可复用资产

- WordPress 原生后台外壳、菜单 API、Settings API、Nonce、权限检查和 `settings_errors()` 提示。
- 现有 AJAX action、请求参数、权限校验和任务/日志/发布状态接口。
- 现有后台媒体库选择器（`wp_enqueue_media()`）和宣传图预览逻辑。
- 现有任务数据结构、模板结构、日志字符串格式与进度/状态数据结构。
- 现有 Gutenberg GEO 侧边栏（WordPress 原生组件，不纳入本次改造）。
- 现有 `admin.js` 中的 AJAX、轮询、媒体选择和表单提交逻辑，可作为 UI 层迁移时的业务逻辑基线。

### 1.5 业务逻辑与不可触碰区域

本次 UI 改版不得改变以下内容：

- 所有 AJAX action 名称、请求参数、返回结构、Nonce 与 `manage_options` 权限校验。
- `wp_ai_publish_config`、`wp_ai_publish_log`、`wp_ai_publish_db_version` 等 WordPress option 与自定义表结构。
- 表单 `action="options.php"`、字段名、隐藏字段、提交处理、数据清理/保存逻辑。
- 任务生成、分类分配、标题去重、发布、Cron、日志、GEO 改写/检测、在线更新逻辑与 Prompt 规则。
- 路由、页面 slug、权限模型、数据库查询、外部 AI API 与更新服务地址。
- Gutenberg GEO 侧边栏的功能和组件行为。

### 1.6 规范差异对照（后台管理 UI 设计规范）

| 规范要求 | 当前项目情况 | 改版方向 |
| --- | --- | --- |
| 信息层级 P0–P3 | 任务/结果/模板/日志信息平铺，主次不清 | 页面首屏固定 P0 工作区，P1 紧邻，P2/P3 折叠或展开 |
| Task Efficiency | 多个操作同级平铺，长表单缺少导航 | 页面级主操作唯一化；长表单加章节导航与固定保存栏 |
| Surface-first 少边框 | 大量装饰性边框与内联样式叠加 | 用背景层次、间距、轻阴影和反白区分区域；保留表单/表格/焦点功能边界 |
| 统一组件与状态 | 按钮、徽章、日志、进度条样式不统一 | 建立语义 Button、Badge、Surface、FilterBar、DataTable、Progress、LogRow 组件 |
| Design Tokens | 无统一 Token | 在阶段 03 定义项目级语义 Token 与作用域 |
| 响应式 | 结果表 9 列，移动端缺少重排规则 | 768px/390px 视口重新组织内容，表格列优先级与横向滚动策略 |
| 可访问性 | 缺少统一 focus-visible、状态文本和键盘方案 | 采用 WCAG 2.2 AA 基线，状态文字+图标，支持键盘与减少动画 |
| 组件按需 | 任务/模板等小表格与结果大表格未区分 | 仅结果表使用 Tabulator；小表使用语义化 table 或轻量 UI |

## 2. 页面与功能清单

| 页面/区域 | 路由/文件 | 主要用户任务 | 关键数据/操作 | 当前问题 | 优先级线索 |
| --- | --- | --- | --- | --- | --- |
| 任务管理列表 | `wp-ai-publish` / `includes/admin-menu.php` | 查看任务状态、创建/编辑/复制/暂停/删除任务、进入结果 | 任务名称、模式、频率、状态、模板、结果入口 | 操作按钮平铺、内联状态样式、缺少状态摘要 | P0 任务与主操作；P1 状态/频率；P2 复制/删除 |
| 任务新建/编辑 | `wp-ai-publish&action=new|edit` / `includes/admin-menu.php` | 配置任务基本资料、分类、计划、生成策略和图片 | 名称、模板、分类关键词、计划时间、暂停状态、生成数量、语言、token、特色图片 | 长表单、折叠交互内联、缺少固定保存栏 | P0 基本信息/计划/保存；P1 分类/生成策略；P2 高级参数 |
| 生成结果与控制台 | `wp-ai-publish-results` / `includes/admin-menu.php`、`admin.js` | 选择任务、生成标题/正文、停止运行、筛选/排序/批量管理结果 | 任务选择、生成数量、生成/发布/停止、状态、进度、分类/状态筛选、分页、批量删除、行编辑 | 控制区与表格拥挤、手写表格交互、窄屏风险 | P0 任务选择/运行控制/状态；P1 结果表；P2 时间戳/列显隐 |
| 指令模板列表/编辑 | `wp-ai-publish-prompt` / `includes/admin-menu.php` | 查看、创建、复制、编辑模板；维护 GEO 规则 | 模板名、网站介绍、内容目的、标题/摘要要求、GEO 规则、默认值恢复 | 单页长表单、GEO 区默认隐藏、内联样式 | P0 模板名/保存；P1 内容字段；P2 GEO 高级规则 |
| API 配置 | `wp-ai-publish-api` / `includes/admin-menu.php` | 配置 API Key、Base URL、Model | API 配置字段、保存、已配置状态 | 表单说明不足、密钥显示控制缺失 | P0 三项字段与保存；P1 已配置/说明 |
| 运行日志 | `wp-ai-publish-log` / `includes/admin-menu.php`、`admin.js` | 查看/筛选日志、开关日志、清除日志 | 时间、级别、模块、摘要、原始行、日志计数、日志开关 | 大 textarea、过滤依赖刷新、难以扫描 | P0 错误与日志可读性；P1 模块筛选/开关；P2 原始详情 |
| 使用教程 | `wp-ai-publish-tutorial` / `includes/admin-menu.php` | 快速了解安装/生成/宏变量/支持信息 | 快速开始步骤、宏变量、支持信息 | 单块文本、Emoji、缺少目录 | P0 快速开始；P1 宏变量；P2 支持信息 |
| 在线更新页 | `auto-updater.php` 输出 | 查看当前/远程版本与更新信息 | 版本、更新状态、更新详情 | 通用组件输出，样式不完全统一 | 兼容适配优先，不改业务 |
| Gutenberg GEO 侧边栏 | `assets/geo-sidebar.js` | 在文章编辑器中执行 GEO 改写/检测 | 模板选择、补充要求、评分、改写回填 | 使用 WP 原生组件，样式独立 | **本次排除**，不纳入批次 |

## 3. 技术风险清单

| 编号 | 风险 | 影响 | 严重度 / 可能性 | 规避或验证建议 |
| --- | --- | --- | --- | --- |
| R-01 | Tailwind 浏览器运行时全局 Preflight/reset 影响 WordPress 后台 | WP 菜单、表格、按钮或第三方插件样式被重置 | 高 / 中 | 插件页面使用独立作用域；Demo 中检查 WP 后台全局元素；如冲突，优先修复隔离方案并记录证据 |
| R-02 | 国内 CDN 不可达、CSP 或站点离线 | 插件后台样式/脚本加载失败 | 中 / 中 | 使用已核验 HTTP 200 的固定版本地址；加载失败时保留清晰错误提示；不在本次擅自改为本地编译 |
| R-03 | jQuery 与 Alpine.js 双重事件绑定 | 按钮重复触发、状态不一致 | 中 / 中 | 每页一次迁移一种交互，明确单一状态所有者；保留 AJAX 业务函数，移除被替换的旧 DOM 绑定 |
| R-04 | Tabulator 与现有服务端分页/排序/筛选参数不一致 | 结果表数据错位或分页重复 | 中 / 中 | 复用 `wp_ai_get_entries` 及其白名单字段；不改接口；在 Demo 与真实站点验证所有参数 |
| R-05 | Tabulator 单元格渲染 XSS | 恶意标题/摘要进入表格 DOM | 高 / 低 | 使用现有转义逻辑或安全 formatter；不把未转义接口数据直接拼接进单元格 HTML |
| R-06 | Tailwind/Alpine/FA 被加载到 Gutenberg 或前台 | 编辑器或站点样式冲突 | 高 / 低 | 仅对插件后台 hook 入队；Gutenberg 明确排除；检查页面源代码与网络请求范围 |
| R-07 | 缺少 WordPress 运行实例与现有截图基线 | 无法在阶段 00–02 验证真实视觉效果 | 中 / 高 | 阶段 04–06 制作独立 Demo + 真实浏览器证据；阶段 07 在测试站点回归并记录未验证项 |
| R-08 | 长表单/高级设置折叠导致关键字段不可见 | 用户漏配置或误操作 | 中 / 中 | P0/P1 默认可见，仅高级低频项折叠；Gate 1 检查内容顺序 |
| R-09 | 内联样式迁移遗漏导致视觉不一致 | 页面局部样式冲突 | 中 / 中 | 以页面为批次清理内联 style，建立统一组件类；每批后做桌面/平板/手机检查 |
| R-10 | 无障碍/响应式回归 | 键盘不可用、对比度不足、横向溢出 | 中 / 中 | 阶段 05–06 做键盘、对比度、减少动画和 1920–390 视口验证 |
| R-11 | 误改业务逻辑/接口 | 生成、发布、保存或日志功能退化 | 高 / 低 | 只改渲染/样式/UI 交互；保留原 AJAX action、字段名、Nonce、权限与隐藏字段；每批对比 diff |
| R-12 | 依赖库许可与升级 | 许可证不合规或版本漂移 | 低 / 低 | 固定版本；仅用 Free v7 图标；记录 CDN 版本；后续升级走单独评审 |

## 4. 本次实施范围说明

### 4.1 目标

在不改变插件业务逻辑的前提下，按后台管理 UI 设计规范和 Web 开发标准规范，重构插件后台页面的信息层级、布局、视觉一致性、响应式和基础交互状态，并建立可持续维护的前端样式与组件规范。

### 4.2 已确认的用户决策

以下内容来自用户 2026-12-26 的确认消息：

- 只修改 UI 界面，功能逻辑不要修改。
- 批准新增并使用 Tailwind CSS v4、Alpine.js 3、Font Awesome Free 7、Tabulator 6.3.0；Tabulator 仅用于“生成结果”表格。
- 正式版本资源采用固定版本国内 CDN，不引入频繁 CSS 编译流程。
- 按 4 个批次顺序实施。
- Gutenberg GEO 侧边栏由 AI 自行决定：本次决定**不纳入**，保持 WordPress Gutenberg 原生组件，后续如需调整另立工作流。

### 4.3 范围内

- 阶段 00–02 的只读审查、信息架构、布局方案、低保真 Wireframe 与交接文档。
- 经 Gate 1 批准后的阶段 03 高保真设计规格。
- 经阶段 03 单独确认后的阶段 04–06 独立 Demo 与浏览器验证。
- 经 Gate 2 批准后的阶段 07 真实插件后台页面分批实现：
  1. 共享 UI 基础 + 任务管理列表/表单
  2. 生成结果与控制台 + Tabulator
  3. 指令模板 + API 配置
  4. 运行日志 + 使用教程 + 更新页兼容适配
- 只修改 UI 呈现层：PHP 模板 markup/class、后台 CSS、后台 UI JavaScript、必要的文档。

### 4.4 明确不在范围

- WordPress 核心、主题、其他插件、宿主站点数据库/服务器配置。
- 插件业务逻辑、AI 生成/发布/GEO 算法、Prompt 内容、数据库表与选项结构。
- AJAX action、Nonce、权限、表单字段名、路由、更新源或更新协议。
- Gutenberg GEO 侧边栏的 UI/交互重构。
- 新增后端接口（如“测试 API 连接”、新日志搜索接口）；如后续需要，单独授权。
- 高保真视觉稿/色彩/字体精修（阶段 03 才可产出）及真实页面代码修改（Gate 2 之后才可进行）。

### 4.5 授权边界

- 当前已完成阶段 00–02 文档；未修改任何 PHP/JS/CSS 业务代码。
- Gate 1 未获用户明确批准前，不得进入阶段 03，不得制作高保真 Demo，不得修改真实业务页面。
- 阶段 03 完成后必须等待用户单独确认，才能进入阶段 04–06。
- Gate 2 未获明确批准前，不得修改真实页面。
- 每一实施批次完成后必须停下并等待用户人工验收。

### 4.6 假设与待确认问题

- 假设：宿主站点允许插件后台页面加载固定版本国内 CDN 资源；若站点存在 CSP 或内网限制，将在阶段 07 前报告并按授权处理。
- 假设：Tailwind 浏览器运行时不会破坏 WordPress 后台核心外观；该风险已在 R-01 记录，最终以真实浏览器证据为准。
- 待用户确认：Gate 1 的 Wireframe 版本、页面范围、信息顺序、区域划分、模块关系、响应式重排和排除项（见 [02-wireframe-and-gate1.md](02-wireframe-and-gate1.md)）。
- 已决策：Gutenberg GEO 侧边栏不纳入本次改版。

## 5. 阶段 00 自检（AI 自检）

| 验收项 | 状态 | 依据 |
| --- | --- | --- |
| 00-M1 目标页面、路由、组件、目标受众、主要任务和约束 | 已完成 | 本文件 §1.3、§2、§4 |
| 00-M2 阶段 00 只读权限与未来授权边界 | 已完成 | 本文件 §4.5；本轮只新增文档，无业务代码修改 |
| 00-M3 设计前技术栈检测清单 | 已完成 | 本文件 §1.1–§1.2；CDN 可达性已验证 |
| 00-M4 页面、组件、路由清单及依赖关系 | 已完成 | 本文件 §1.3、§2 |
| 00-M5 当前 UI 问题与可复用资产 | 已完成 | 本文件 §1.3–§1.4 |
| 00-M6 业务逻辑与不可触碰区域 | 已完成 | 本文件 §1.5 |
| 00-M7 技术限制、风险与建议实施顺序 | 已完成 | 本文件 §3；四批次顺序见 §4.3 |
| 00-M8 后台设计规范差异对照 | 已完成 | 本文件 §1.6；未读取前台设计规范 |
| 00-M9 实施范围、范围外、假设与待确认问题 | 已完成 | 本文件 §4 |
| 00-M10 未制作 Wireframe/高保真 Demo，未修改业务代码 | 已完成 | 本轮新增文档仅位于 `docs/ui/` 及既有文档更新；后续由 `git diff --name-only` 复核 |
| 00-M11 四项交付物齐全 | 已完成 | 本文件合并四个阶段 00 交付物章节，见 §1–§4 |
| 00-M12 未把未来授权当成当前操作授权 | 已完成 | 本文件 §4.5；Gate 1/2 未越过 |

AI 自检结论（仅代表 AI 自查，不代表用户批准）：阶段 00 必须项均已完成，用户已确认范围与技术栈，可进入阶段 01。

## 6. 用户人工审核记录

| 审核项 | 用户结论 | 备注 |
| --- | --- | --- |
| 00-U1 目标、页面/组件范围与不在范围 | 已确认 | 用户确认只修改 UI，功能逻辑不改；Gutenberg GEO 侧边栏由 AI 决定排除 |
| 00-U2 授权边界 | 已确认 | 用户确认进入阶段 01，按阶段门控推进 |
| 00-U3 业务逻辑与不可触碰区域 | 已确认 | 用户明确要求功能逻辑不要修改 |
| 00-U4 实施范围、假设与待确认问题 | 已确认 | 用户确认 4 个批次顺序与 CDN 方案 |
| 00-U5 技术栈检测与新增依赖 | 已确认 | Tailwind CSS v4、Alpine.js 3、Font Awesome Free 7、Tabulator 6.3.0；Tabulator 仅用于生成结果表；固定版本国内 CDN |
