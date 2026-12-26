# 避坑记录

## PITFALL-001：Git 仓库根目录被误建在空子目录

- 现象：实际插件文件位于 `wordpress-ai-publish/`，但 Git 元数据位于空的 `wordpress-ai-publish/wordpress-ai-publish/`，且没有配置远端。
- 原因：工作区或初始化过程在错误的目录层级执行了 `git init`。
- 解决方法：将 `.git` 移回实际插件根目录，配置 `origin`，确认工作区与 GitHub 文件树一致后删除空子目录。
- 相关文件：仓库根目录与 `.git/config`。
- 状态：已解决

## PITFALL-002：本机工具锁文件被误提交

- 现象：GitHub 上曾跟踪 `.opencode/server.lock.json`，其中包含本机工作区路径、端口和随机访问密码。
- 原因：工具生成的本地锁文件未从提交范围排除。
- 解决方法：从 Git 跟踪中删除该文件，并在 `.gitignore` 中忽略 `.opencode`。
- 相关文件：`.gitignore`。
- 状态：已解决

## PITFALL-003：本地系统与编辑器文件会再次产生

- 现象：macOS 和 Claude Code 会在项目目录生成本地 `.DS_Store`、`.claude/settings.local.json`。
- 原因：本机应用自动生成；维护者要求不保留这些额外文件，且已移除对应的 `.gitignore` 规则。
- 解决方法：当前提交前检查 `git status --short --ignored --untracked-files=all`，发现后手动删除；不要把本机配置提交到 GitHub。
- 相关文件：项目根目录、`.gitignore`。
- 状态：监控中

## PITFALL-004：发布元数据分散在多个位置

- 现象：插件版本、兼容版本、更新日志同时存在于 `wordpress-ai-publish.php`、`README.txt` 和更新服务 JSON；当前 `Tested up to` 在插件头为 `6.7`，在 `README.txt` 和更新 JSON 为 `6.9.5`。
- 原因：版本发布需要手工同步多个文件，容易遗漏。
- 解决方法：发布前逐项核对 `Version`、`Stable tag`、`Requires at least`、`Requires PHP`、`Tested up to`、`Last Updated` 与远程 JSON，再进行提交和上传。
- 相关文件：`wordpress-ai-publish.php`、`README.txt`、远程更新 JSON。
- 状态：监控中

## PITFALL-005：在线更新缓存与远程数据不同步

- 现象：更新服务 JSON 或发布包更新后，插件后台可能仍显示旧版本信息。
- 原因：`includes/auto-updater.php` 将远程数据缓存一天（`DAY_IN_SECONDS`），且仅在特定更新/激活事件中清理缓存。
- 解决方法：确认远程 URL 可访问、JSON 版本高于本地，并在测试站点触发更新检查或清理对应 transient 后复测。
- 相关文件：`includes/auto-updater.php`、插件头 `Update URI`。
- 状态：监控中

## PITFALL-006：本机存在多个项目副本

- 现象：本机其他目录和更新服务下载目录可能保存插件的旧副本或发布副本。
- 原因：开发、打包和分发过程产生多份文件。
- 解决方法：以 Git 仓库 `/Users/xulong/Work/Website/plugins/wordpress-ai-publish` 为源码唯一来源；修改或提交前确认 `pwd` 与 `git rev-parse --show-toplevel`。
- 相关文件：项目根目录。
- 状态：已解决
