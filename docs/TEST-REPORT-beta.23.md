# 2.0.0-beta.23 测试与发布记录

## 目的

2026-12-01 用户逐条回复遗留清单，同意（“同意”）以下三件合成一个版本：

1. beta.22 留下的缺口：访客拒绝 Cookie、第一页是直接打开的、翻页后才提交，站内链接只带了“直接打开”，没带第一页是不是首页，只能按提交页判断，一般记成“来源未提供”。
2. 同一个人 24 小时内用不同的广告点击再提交，Google Ads 会多记一次（10/28 实测约 2%；同一次点击的重复提交已由“每次点击只算一次”去掉）。用户：“对只记一次”。
3. 翻页后提交、提交页网址只剩点击编号时，后台记录里的内部“系列”字段（attribution.campaign）是空的。询盘中心“系列”一栏和小满标题用的是表单字段，不受影响。方威 11/29–30 两天 67 条里 18 条是这样，例如 FW-N5850。

同日看真实询盘又发现两处，用户同意（“同意”）一并加入：

4. 在安卓谷歌 App 里点的广告（FW-N5914、HJ-N7776），来源说明写成“从安卓 App 打开（com.google.android.googlequicksearchbox）”：广告询盘不该有来源说明，而且应写 App 名字。
5. 华腾 Facebook 主页简介里的链接（`utm_source=fb&utm_medium=bio&utm_campaign=fb_01`，HT-N13340、HT-N13344）记成“Facebook 社媒（付费/自然未确定）”，看不出是主页来的。
6. 询盘中心筛选（用户：“现在的功能不太好用”，选了快捷日期、来源和系列下拉、产品和小满状态筛选）。

## 变更

- `form-context.js`：
  - 未同意 Cookie、第一页没有来源网址（直接打开）时，`#xi=` 除 `src=direct` 外再带一位 `h`：第一页是首页（`/` 或 `/es/`、`/es_ar/`、`/pt-br/` 等语言首页，与服务器同一规则）为 `h=1`，否则 `h=0`。只带是 / 否，不带路径。
  - 后面的页面读取后随表单发 `_request.entry_page`（home / inner），并继续带到下一页。旧标记没有 `h` 时不发、也不补。
  - 网站来源、App 来源、同意了 Cookie 的访客都不带这一位。
- `request-attribution.php`：
  - 带过来的来源是“直接打开”且有 `entry_page` 时，按第一页记“直接访问（多为输入网址或书签）”或“来源未提供（多为 App 或邮件里的链接）”，attribution 存 `entry_page`。来源说明写“第一页是直接打开的首页 / 内页”。没有 `entry_page`（旧标记）时与 beta.22 相同。
  - `with_codes()` / `fill_codes()`：提交页网址有点击编号、没有系列代码时，用本页记下的同一页快照（带过来的落地页代码），或同意 Cookie 时记下的落地页（30 天内），补上系列、广告组、关键词、设备、地区等代码，attribution 记 `codes_from`（page_snapshot / consented_landing）。条件：两边至少有一个点击编号相同，且没有不同的点击编号。来源标签、依据、同意状态和点击编号都不变。
- `native-inquiry-center.php`：提交页网址带参数时的两条快速路径也做上面的补全。
- `conversions.php`：
  - 感谢页标记：来源是直接打开时，按标签带 `h=1`（直接访问）或 `h=0`（来源未提供）；补全后的系列代码也随标记带过去，点击编号仍不带。
  - 同一邮箱（小写、Gmail 忽略点）或电话（数字的后 9 位）在本站 24 小时内已有一条询盘的 Google Ads 转化发出（claimed / callback）时，新询盘的回执 `ads_state` 记为 `repeat`，不发给 Google Ads；GA4、询盘中心、小满照常。测试询盘不参与判断。只有发出过的才算，记为 repeat 的不算。邮箱和电话只用来比对，不写进回执表。
  - `claim()` 对 repeat 返回 `dispatch=false, reason=repeat_contact`；前端本来就只发回执里标为 pending 的渠道。
- `analysis-query.php`：发送状态多一种 `repeat`，并写明含义。
- `request-attribution.php` 的 `note()`：广告询盘（Google Ads、Microsoft Ads、各种“…广告”）不写来源说明；安卓 App 写名字（谷歌、WhatsApp、Gmail…），认不出的才写包名。
- `inquiry-source.php`：社媒链接的 `utm_medium` 是 bio / link_in_bio / linkinbio / profile 时记“<平台> 社媒（主页链接）”，例如“Facebook 社媒（主页链接）”；小满来源仍按 Facebook / Instagram / TikTok 走 FB / INS / TK。
- `dashboard/`：询盘中心高级筛选加快捷日期（今天、昨天、近 7 天、近 30 天、本月、上月）；询盘来源、广告系列改成可勾选多项的下拉（带条数、可输入几个字缩小列表，按所选值精确匹配；旧的手打链接仍按包含匹配）；新增产品下拉和小满同步状态（成功 / 结果不确定 / 失败或被拒 / 等待 / 未同步）。下拉里的值和条数每 30 分钟统计一次（华腾 1.3 万条约 2 秒），平时打开页面不重算。
- 已有询盘和回执不改。版本 `2.0.0-beta.23`。

## 测试

- 新增 `tests/entry-page-codes.test.php` 40 项（其中 9 项是第 4、5 条：广告询盘无来源说明、App 名字、主页链接标签和小满渠道）：第一页首页 / 内页决定标签、来源说明、旧标记退回 beta.22 的做法、非法值忽略、网站来源和广告代码优先、App 内置浏览器优先、同意 Cookie 不用标记、感谢页标记 `h`；补系列代码：同一页快照、同意 Cookie 的落地页、点击编号不同或没有共同编号不补、已有系列不改、无同意 / 过期 / 站外地址不用、其他字段保留、感谢页标记带系列不带点击编号。
- 新增 `tests/repeat-contact.test.php` 18 项（内存 SQLite）：同邮箱 / 同电话不同写法 / Gmail 点号记 repeat；他人、未发出的、超过 24 小时的、测试询盘不算；23 小时内、正在发送（claimed）的算；repeat 不发 Ads、GA4 照常；回执表不含邮箱电话。
- 新增 `tests/entry-page.test.cjs` 6 项：首页 / 语言首页 / 内页的 `h`、标记里只有 src、h、t；后面页面随表单发送并继续携带；旧标记和非法值不发不补；网站和 App 来源不带；广告落地页带代码和 `h`、不带点击编号；同意 Cookie 不发；标记过期一并失效。
- 新增 `tests/dashboard-filters.test.php` 19 项：勾选值清洗去重、来源和系列精确匹配、产品、小满状态三类条件、旧链接包含匹配、快捷日期、隐藏字段和链接、下拉条数和缓存。小满状态条件在方威真实数据上只读核对：结果不确定 1 条（FW-N5872），0.24 秒。
- `source-detail.test.php`：安卓 App 来源说明改为 App 名字。
- 其余 PHP 测试、五站兼容测试通过，前端 163 项全部通过；`build-release.test.php` 仅最后一项“临时夹具完全删除”在 Windows 失败（与前几版相同）。
