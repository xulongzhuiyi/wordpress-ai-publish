# WordPress AI Publish 后台 UI 改版项目

> 当前状态：阶段 00–02 文档已完成；Gate 1 已批准（WF-v1.0，全部范围内页面）；下一步阶段 03 高保真 UI 设计。
> Wireframe 版本：`WF-v1.0`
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
- [阶段交接记录](HANDOFF.md)

## 当前 Gate 状态

| 阶段/节点 | 状态 | 说明 |
| --- | --- | --- |
| 阶段 00 任务分析与技术审查 | 已确认（用户已确认范围与技术栈） | 只读审查；未修改业务代码 |
| 阶段 01 信息架构与布局设计 | 已完成，随 Gate 1 获批准 | 无独立 Gate |
| 阶段 02 Wireframe 设计与审核 | 已完成，用户已批准 WF-v1.0 | **Gate 1：已批准（全部范围内页面）** |
| 阶段 03 高保真 UI 设计 | 未开始（下一步） | Gate 1 已批准，可进入；完成后须等待用户单独确认 |
| 阶段 04–06 HTML Demo、交互与 Demo 验收 | 未开始 | 需阶段 03 另行确认后进入 |
| 阶段 07 真实页面分批实施 | 未开始 | 需 Gate 2 明确批准后进入 |
| 阶段 08 最终回归与交付 | 未开始 | 最终等待人工验收 |

## 证据与限制

- 本节阶段 00–02 为只读调查和文档交付，未修改 PHP、JavaScript、CSS 或业务配置。
- 仓库内没有现成的 WordPress 后台截图或浏览器测试基线；阶段 04–06 将通过独立 HTML Demo 和真实浏览器验证补足视觉/交互证据，真实 WordPress 站点回归放在后续实施批次中执行。
- 所有 CDN 地址已于 2026-12-26 通过 `curl` 检查返回 HTTP 200；真实 WordPress 后台中的 Tailwind 浏览器运行时隔离仍须在 Demo 与真实站点阶段验证。
