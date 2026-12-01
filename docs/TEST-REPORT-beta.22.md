# 2.0.0-beta.22 测试与发布记录

## 目的

2026-12-01 复查 HT-N13334、HT-N13329、TQ-N1352、RF-N614、RF-N605：三条“直接访问 / 来源未提供”都是同意 Cookie、这次访问第一页没有来源网址（两条第一页是首页、一条是法语产品页）；两条“未知（站内访问）”是拒绝 Cookie、来源没带过来，但页面没记录原因。用户同意（“同意”）把这几种情况分开，并记下原因。

## 变更

- `inquiry-source.php`：
  - 没有来源网址：这次访问第一页是首页（含 `/es/`、`/es_ar/` 等语言首页）记“直接访问（多为输入网址或书签）”，是内页记“来源未提供（多为 App 或邮件里的链接）”。旧名称“直接访问 / 来源未提供”仍可识别。
  - 安卓从 App 打开时浏览器给的 `android-app://<包名>/`：谷歌 App → Google 自然搜索；Gmail / Outlook / Yahoo Mail → 邮件（…）；WhatsApp / Telegram / 微信 / Messenger / Viber / LINE → 聊天（…）；Facebook / Instagram / YouTube / TikTok / LinkedIn → 社媒；其他 → 其他 App：包名。广告标记仍然优先。
  - 网页版邮箱（mail.google.com、outlook.live.com 等）、web.whatsapp.com、LinkedIn 网站、`utm_source=whatsapp / linkedin` 同样识别；LinkedIn、Snapchat、Pinterest、X 加入社媒。
  - 按 User-Agent 识别 App 内置浏览器：Facebook、Instagram、Messenger、LinkedIn、TikTok、微信、LINE、Snapchat、Pinterest、X、谷歌 App（GSA）。
- `request-attribution.php`：
  - 来源网址可以是安卓 App（`safe_ref`）；来源平台统一由 `platform_of()` 给出（两种新的直接访问都是 direct_or_unknown，站内访问规则不变）。
  - 没有来源网址（两种直接访问、站内访问）且在 App 内置浏览器里提交：按 App 记，attribution 存 `in_app`。真实来源网址和广告标记都优先于 User-Agent。
  - 拒绝 Cookie 仍记“未知（站内访问）”的：存页面报告的原因 `chain_break`（expired / reload / back_forward / no_marker / broken，其他值记 unknown），停留超时另存 `chain_age_min`。
  - `note()`：询盘详情新增“来源说明”（A9），说明首页 / 内页直接访问、安卓 App、App 内置浏览器、带过来的来源，或站内访问断在哪一步。
- `form-context.js`（诊断版本 1.0.8）：安卓 App 来源原样保留（不再当成直接打开），未同意 Cookie 时随 `#xi=` 带到后面的页面；从本站页面打开但没有可用标记时，表单数据带 `chain`：没带标记 / 刷新 / 后退前进 / 标记过期（附分钟数）/ 标记损坏；在本页停留超过 2 小时后提交也记为过期。
- `conversions.php`：感谢页标记也带安卓 App 来源；两种新的直接访问都带 direct。
- `native-inquiry-center.php`、`provider.php`：详情显示“来源说明”；“首次 / 本次来源网站”可以显示安卓 App。
- 不存个人信息、不查服务器访问记录；已有询盘不改。版本 `2.0.0-beta.22`。

## 模拟

全新的无痕浏览器，不提交表单，只读表单将要发送的数据，再按插件规则计算来源。beta.21 一列是线上；beta.22 一列是测试浏览器换用新脚本、服务器端用新代码在本地计算。

| 场景 | beta.21 | beta.22 | 来源说明（beta.22） |
|---|---|---|---|
| A 直接打开华腾首页 → 点“联系我们”（同意 Cookie，同 HT-N13329） | 直接访问 / 来源未提供 | 直接访问（多为输入网址或书签） | 这次访问的第一页是首页（/），浏览器没有提供来源网址 |
| B 直接打开荣丰法语产品页（同意 Cookie，同 RF-N614） | 直接访问 / 来源未提供 | 来源未提供（多为 App 或邮件里的链接） | 这次访问的第一页是内页（/fr/product/30hp-304-compact-tractor/），浏览器没有提供来源网址 |
| D 在 Facebook App 里打开同一产品页 | 直接访问 / 来源未提供 | Facebook 社媒（付费/自然未确定） | 在 Facebook App 的内置浏览器里打开，没有来源网址 |
| E 拒绝 Cookie：谷歌进站 → 产品页 → 联系页 → 刷新 | 未知（站内访问） | 未知（站内访问） | 访客拒绝 Cookie，来源没带过来：刷新了页面 |
| F 拒绝 Cookie：在产品页停了 2 小时 15 分才点“联系我们” | 未知（站内访问） | 未知（站内访问） | 访客拒绝 Cookie，来源没带过来：上一页停留超过 2 小时（约 2.3 小时） |

安卓 App 来源（如从 WhatsApp 打开）电脑上的浏览器无法模拟，由自动测试覆盖。

## 测试

- 新增 `tests/source-detail.test.php` 37 项：首页 / 语言首页 / 内页、安卓 App 各类、网页版邮箱和 LinkedIn、User-Agent 识别、广告和真实来源优先、带过来的 App 来源、站内访问的各种原因、来源说明文字、感谢页标记。
- 新增 `tests/source-detail.test.cjs` 6 项：安卓 App 来源保留和携带、同意 Cookie 的首次来源、没带标记 / 刷新 / 后退、标记过期（分钟数）/ 损坏 / 时间在未来、本页停留超 2 小时、不该报原因的情况。
- `carried-codes.test.cjs`：安卓 App 来源改为保留为 App；`carried-attribution.test.php`：直接打开的内页改为“来源未提供”。
- 其余 PHP 测试、五站兼容测试通过，前端 157 项全部通过；`build-release.test.php` 仅最后一项“临时夹具完全删除”在 Windows 失败（与前几版相同）。
