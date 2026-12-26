# 阶段 03：Motion Specification（动效与微互动规格）

> 版本：HF-Motion-v1.0
> 日期：2026-12-26
> 状态：HF-v1.0 已由用户确认；用户授权跳过独立 HTML Demo/Gate 2，P0 与采用项 P1 已随真实插件 UI 落地并通过本地模板浏览器回归
> 关联：[高保真 UI 设计规格](03-high-fidelity-ui-design.md)、后台管理 UI 设计规范与阶段 03 任务书。

本文件定义动效与微互动规格。原计划在阶段 05 的独立 Demo 中实现；用户随后明确授权直接修改真实插件代码，因此本轮已在真实模板与 `admin.css` / `admin.js` 中实现，并在临时模板浏览器环境中验证。P0 基础交互反馈不得以“按需实现”为由省略。

## 1. 动效原则

- 动效服务于状态理解、空间关系和操作反馈，不做无意义装饰。
- 进入用快速响应后柔和停下（ease-out）；退出更快更直接（ease-in）；布局/状态切换可用 ease-in-out 或克制的高阻尼过渡。
- 进度条等连续数值映射使用 linear；其他 UI 过渡优先非线性曲线。
- 动效不能延迟内容可见、按钮响应或键盘操作；不能用来掩盖加载慢或状态不明确。
- 遵守 `prefers-reduced-motion`，并考虑后台用户长时间操作的疲劳感。

## 2. Motion Tokens（已落地，真实 WP 站点待复核）

| Token | 建议时长 | 建议曲线 | 使用场景 |
| --- | --- | --- | --- |
| `--wpa-duration-press` | 100ms | `--wpa-ease-standard`（cubic-bezier(0.2, 0, 0, 1)） | 按钮按下、开关状态变化 |
| `--wpa-duration-fast` | 140ms | `--wpa-ease-exit`（cubic-bezier(0.4, 0, 1, 1)） | 菜单/Tooltip/Toast 退出、Dialog 关闭 |
| `--wpa-duration-base` | 180ms | `--wpa-ease-enter`（cubic-bezier(0.22, 1, 0.36, 1)） | 菜单/Tooltip/Toast/Dialog/Drawer 进入、Toast 出现 |
| `--wpa-duration-expand` | 220ms | `--wpa-ease-standard` | Accordion 展开、章节内容切换 |
| `--wpa-duration-collapse` | 160ms | `--wpa-ease-exit` | Accordion 收起 |
| `--wpa-duration-progress` | 200ms | `linear` | 进度条宽度变化（连续数值映射） |
| `--wpa-duration-slow` | 280ms | `--wpa-ease-standard` | 大型 Drawer/较复杂空间过渡（少量使用，真实 WP 站点复核） |

颜色/背景变化可复用对应 duration，但不得把每个 hover 都做成大幅位移动效；形态与位置变化以 transform/opacity 为主，避免动画触发布局重排。

## 3. P0 基础交互反馈（必须实现）

P0 不是“动画”，而是可操作性和状态完整性；即使 reduced-motion 下也必须保留。适用于本项目的组件如下：

- Button：default、hover、active/pressed、focus-visible、disabled；异步操作含 loading（spinner + 文案 + aria-busy）与 success/error 反馈。
- Link / WP 页面导航：hover、active、focus-visible；当前页面/当前项有非颜色标识（文字/反白/图标）。
- Input / Textarea / Select：default、hover、focus-visible、disabled；校验错误可用文字 + 图标 + 语义色呈现。
- Checkbox / Radio：选中、未选中、disabled、focus-visible；label 包装点击区。
- Switch：关闭、开启、disabled、focus-visible、请求中 loading；状态文字可见。
- Tabs / SectionNav：当前项、切换后的内容可见性、hover/focus；不依赖动画完成切换。
- Accordion：展开/收起功能与状态、aria-expanded、键盘 Enter/Space；展开/收起本身 P0，平滑高度 P1。
- Dropdown / Menu：展开/关闭、选中/取消、焦点管理、Esc 关闭、关闭后焦点返回；触发器和菜单项键盘可达。
- Table Row：hover、active/selected、focus-visible；行内操作按钮可聚焦；加载/空/错误态明确。
- Pagination：当前页、切换反馈、首末页禁用、键盘可达。
- ProgressBar：确定进度、百分比/状态文字、role 与 aria-valuemin/max/now；进度变化本身即时可读。
- Dialog / Drawer：打开/关闭、焦点陷阱、Esc 关闭、关闭后返回触发元素；初始焦点合理；取消/确认状态明确。
- Toast / InlineAlert：出现、关闭、成功/错误语义反馈；错误反馈不能自动消失且无法恢复。
- LogRow：展开/收起原始详情、focus-visible、轮询/拉取失败状态。

## 4. P1 增强型微互动（按场景采用）

| P1 项 | 本项目取舍 | 规格与理由 |
| --- | --- | --- |
| Accordion 平滑高度 | 采用 | 展开 220ms ease-standard，收起 160ms ease-exit；用于任务/模板/高级设置分区，避免内容突然跳动；reduced-motion 下即时切换 |
| Dialog/Drawer 淡入淡出与轻微位移 | 采用 | 进入 180ms ease-out + 轻微 opacity/8px 位移；退出 140ms ease-in；不延迟点击/键盘操作；用于删除确认、结果行编辑 |
| Toast 进入/退出 | 采用 | 进入 180ms ease-out（opacity + 6px 位移），退出 140ms ease-in；成功自动消失约 5s，错误保留关闭按钮 |
| Tooltip 显示过渡 | 采用（仅必要时） | 延迟约 200–300ms 后 160ms fade-in，退出 120ms；仅图标按钮/术语说明，不承载唯一关键信息 |
| 按钮按下反馈 | 采用 | 100ms 背景/文字色阶或极轻微 press 反馈；不产生大幅缩放，避免连续点击疲劳 |
| Table Row hover/选中背景过渡 | 采用 | 120ms ease-out 背景色阶变化；不影响数据加载与键盘操作 |
| 进度条宽度过渡 | 采用 | 200ms linear；仅用于连续进度映射，同时保留百分比文本 |
| 列表/页面进入 Stagger | 不采用 | 后台任务需要立即读取，不为装饰延后内容；避免长列表逐行等待 |
| Skeleton Shimmer | 不采用 | 数据请求通常较短且已有状态文本/进度；使用静态占位/loading 状态即可，避免持续动画干扰 |

## 5. P2 高级动态效果（可选，本次不采用）

以下 P2 能力本次保持可选但不实施，不为满足清单增加无必要复杂度：

- Scroll-driven Animation、Parallax、Magnetic Button、Cursor Interaction。
- Shared Element Transition、Morphing Transition、Complex Spring Physics、Inertia/Decay。
- FLIP 重排动画（当前后台无拖拽排序需求）。
- Count-up / Number Transition（避免用户误读实时后台数值；数字直接准确显示）。
- 复杂页面进入/列表 Stagger 动画。

如未来真实需求需要其中某一项，须作为独立设计变更重新评审，不默认加入后台页面。

## 6. Reduced Motion 与降级策略

- 监听 `prefers-reduced-motion: reduce`：
  - 关闭/缩短非必要 transition 与 animation（duration 约 0.01ms 或直接无过渡）；
  - Accordion 平滑高度、Dialog/Drawer、Toast、Tooltip 淡入淡出降级为即时显示/隐藏；
  - 进度条不再平滑宽度动画，直接显示最新值；
  - 不禁用 P0 状态反馈：loading、成功/错误、焦点环、选中/展开状态仍立即可见。
- 键盘和焦点管理优先于视觉动画；任何过渡都不得拦截点击、键盘或输入。
- 移动端触摸：按钮/菜单项/表单控件按触控目标规格保证可点，不给触摸交互添加延迟或依赖 hover 的动画；不要在触摸时触发 300ms 点击延迟。

## 7. 阶段分工

- 阶段 03：确定本规格、P0/P1/P2 取舍与初始 Token（本文件）。
- 阶段 04–06 独立 HTML Demo、微互动 Demo 与 Gate 2：已由用户明确授权跳过（见 ADR-006）。
- 阶段 07 真实插件实施：已在真实模板、`admin.css` 与 `admin.js` 实现 P0 与采用的 P1，包括 reduced-motion、Toast 与 Dialog 焦点陷阱、统一确认与错误提示关闭；本地模板浏览器回归已通过，真实 WordPress 后台仍需复核。
