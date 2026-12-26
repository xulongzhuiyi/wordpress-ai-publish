# WordPress AI Publish 后台 UI 改版项目

> 当前状态：阶段 00–03 文档已完成；Gate 1 已批准；**HF-v1.0 已由用户确认**；用户授权跳过独立 HTML Demo/Gate 2，真实插件后台 UI 四批次改造已完成并通过本地真实模板浏览器回归，待真实 WordPress 测试站点回归与用户最终验收。
> Wireframe 版本：`WF-v1.0`；高保真规格版本：`HF-v1.0`
> 更新时间：2026-12-26

## 目标与边界

本项目只优化 WordPress AI Publish 插件后台页面的 UI、布局与交互表现，不修改业务逻辑、API、数据库结构、选项名、权限/Nonce、路由、表单字段、Prompt 规则、在线更新源或 Gutenberg GEO 侧边栏。

## 已确认的技术决策

- 新增并使用：
  - Tailwind CSS v4（浏览器构建，固定版本）
  - Alpine.js 3（固定版本）
  - Font Awesome Free v7（固定版本）
  - Tabulator 6.3.0（仅用于“生成结果”表格）
- 正式版本资源使用固定版本国内 CDN，不引入 CSS 编译流程：
  - Tailwind CSS v4.3.3：`https://registry.npmmirror.com/@tailwindcss/browser/4.3.3/files/dist/index.global.js`
  - Alpine.js 3.14.1：`https://cdn.bootcdn.net/ajax/libs/alpinejs/3.14.1/cdn.min.js`
  - Font Awesome Free 7.0.0：`https://cdn.bootcdn.net/ajax/libs/font-awesome/7.0.0/css/all.min.css`
  - Tabulator 6.3.0：`https://cdn.bootcdn.net/ajax/libs/tabulator/6.3.0/css/tabulator.min.css` 与 `https://cdn.bootcdn.net/ajax/libs/tabulator/6.3.0/js/tabulator.min.js`
- Gutenberg GEO 侧边栏不纳入本次后台 UI 改版；保持现有 WordPress 原生 Gutenberg 组件，后续如需调整另立 UI 工作流。
- 实施顺序：
  1. 共享 UI 基础 + 任务管理列表/表单
  2. 生成结果与控制台 + Tabulator
  3. 指令模板 + API 配置
  4. 运行日志 + 使用教程 + 更新页兼容适配

## 文档导航

- [阶段 00：任务分析与技术审查](00-review.md)
- [阶段 01：信息架构与布局设计](01-information-architecture.md)
- [阶段 02：Wireframe 与 Gate 1 提交材料](02-wireframe-and-gate1.md)
- [阶段 03：高保真 UI 设计规格](03-high-fidelity-ui-design.md)
- [阶段 03：Motion Specification](03-motion-spec.md)
- [阶段 03：规范验证点与待验证参数](03-validation.md)
- [阶段交接记录](HANDOFF.md)

## 当前 Gate 状态

| 阶段/节点 | 状态 | 说明 |
| --- | --- | --- |
| 阶段 00 任务分析与技术审查 | 已确认（用户已确认范围与技术栈） | 只读审查；未修改业务代码 |
| 阶段 01 信息架构与布局设计 | 已完成，随 Gate 1 获批准 | 无独立 Gate |
| 阶段 02 Wireframe 设计与审核 | 已完成，用户已批准 WF-v1.0 | **Gate 1：已批准（全部范围内页面）** |
| 阶段 03 高保真 UI 设计 | 已完成，用户已批准 HF-v1.0 | 批准原话：“确认 HF-v1.0，进入阶段 04 HTML Demo 开发，并同步 GitHub。” |
| 阶段 04–06 HTML Demo、交互与 Demo 验收 | 已跳过（用户授权） | 用户随后明确指示：“不用写html模拟器了，直接修改插件代码吧”；见 ADR-006 |
| 阶段 07 真实页面分批实施 | 已完成代码改造，待真实 WP 站点回归与用户验收 | 四批次均直接修改真实插件 UI，业务接口与表单字段保持不变 |
| 阶段 08 最终回归与交付 | 进行中（本地模板回归通过） | 待真实 WordPress 测试站点与用户最终验收 |

## 证据与限制

- 已直接修改 `includes/admin-menu.php`、`admin.js`、`admin.css`，覆盖任务管理列表/表单、生成结果与控制台、指令模板、API 配置、运行日志、使用教程，以及在线更新页兼容样式；Gutenberg GEO 侧边栏未修改。
- 验证证据：全量 PHP lint 与 JS 语法检查通过；真实插件模板在临时 WordPress 函数桩环境中渲染，8 个页面 × 1440/768/390 共 24 组，控制台错误 0、页面横向溢出 0；筛选、编辑保存、批量确认、手机结果表、Alpine 表单、GEO 折叠、API Key、日志展开/清除、确认弹窗焦点陷阱与错误 Toast 关闭均通过。更新页兼容样式在 1440/390 通过。
- 限制：以上浏览器回归未加载真实 WordPress 后台外壳；真实 WordPress 测试站点的样式隔离、Sticky 偏移、Gutenberg GEO 侧边栏隔离与 AI 生成/发布业务回归仍需执行。
- 所有 CDN 地址已于 2026-12-26 确认固定版本；Tailwind 浏览器运行时只输出 theme + utilities，明确不加载全局 Preflight，避免重置 WordPress 后台原生样式。
