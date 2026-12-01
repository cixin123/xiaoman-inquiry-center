# 2.0.0-beta.25 测试与发布记录

## 目的

beta.24 上线后，用户看了小满标签说：“取消小满标签，历史的小满移除掉，不好用”。

## 已在线上先做（2026-12-01，不等发版）

- 六站放了临时 mu-plugin `xi-tags-off.php`（过滤器 `xi_xiaoman_tags_enabled` 返回 false），标签读取立即停止。
- 撤掉后台任务 `xi_tags_tick_v1`；删除每条询盘的标签数据和计划选项（华旌 50、方威 40、华腾 40、通衢 40、荣丰 40、安行 30 条）。删除前备份在各站 `.xi-private/xi-tags-removed-20261201/`。
- 复查六站：读取关闭、任务 0、标签数据 0。小满同步（询盘发到小满）没有动。

## 变更

- 删除 `xiaoman-tags.php` 和它的加载、停用钩子。
- 询盘中心（`dashboard/dashboard.php`）回到 beta.23 的写法：没有标签行、详情行、“小满标签”筛选和导出列。
- `provider.php`：令牌改回只申请 `lead`（beta.24 为读标签加的 `company` 不再需要）。
- 保留 beta.24 的筛选下拉显示修复（`dashboard.css`：勾选框 16px，名字一行显示）。
- 删除 `tests/xiaoman-tags.test.php`、`tests/token-scope.test.php` 及 CI 里的两行。
- 插件目录与 beta.23 相比只差 `dashboard.css` 的修复和版本号。版本 `2.0.0-beta.25`。
- 升级脚本在升级后删掉临时 mu-plugin，并再确认没有标签任务和数据。

## 测试

- 其余 PHP 测试、五站兼容测试通过，前端 163 项全部通过；`build-release.test.php` 仅最后一项“临时夹具完全删除”在 Windows 失败（与前几版相同）。
