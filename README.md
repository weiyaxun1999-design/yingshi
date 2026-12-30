# QzlwCMS V1.0 影视采集系统

PHP + MySQL 的影视采集与展示系统，包含完整前台、后台管理与安装向导，界面采用 **Bento Grid（便当盒布局）** 风格。
兼容苹果CMS v10 的 XML / JSON 采集接口协议，不下载、不保存任何影视资源文件，只保存接口返回的播放地址与封面外链。
> 可直接替代苹果CMS v10使用 欢迎使用二次开发

> 程序不内置任何默认管理员账号或默认密码。管理员账号、密码与后台入口均由安装者在安装向导第 3 步自行设置。

## 界面截图

> 以下截图取自系统实际界面（演示数据）。

### 前台页面

| 首页 | 分类页 |
| --- | --- |
| ![首页](docs/screenshots/front-home.jpg) | ![分类页](docs/screenshots/front-category.jpg) |

| 详情页 | 播放页 |
| --- | --- |
| ![详情页](docs/screenshots/front-detail.jpg) | ![播放页](docs/screenshots/front-play.jpg) |

| 详情页选集 | 搜索页 |
| --- | --- |
| ![详情页选集](docs/screenshots/front-detail-episodes.jpg) | ![搜索页](docs/screenshots/front-search.jpg) |

| 登录 | 注册 |
| --- | --- |
| ![登录](docs/screenshots/front-login.jpg) | ![注册](docs/screenshots/front-register.jpg) |

| 账号设置 | 修改用户名 |
| --- | --- |
| ![账号设置](docs/screenshots/front-account.jpg) | ![修改用户名](docs/screenshots/front-account-name.jpg) |

| 播放记录 | 手机端首页 |
| --- | --- |
| ![播放记录](docs/screenshots/front-history.jpg) | ![手机端首页](docs/screenshots/front-mobile-home.jpg) |

### 后台管理

| 后台登录 | 控制台 |
| --- | --- |
| ![后台登录](docs/screenshots/admin-login.jpg) | ![控制台](docs/screenshots/admin-dashboard.jpg) |

| 采集源 | 添加采集源（二级弹窗） |
| --- | --- |
| ![采集源](docs/screenshots/admin-sources.jpg) | ![添加采集源](docs/screenshots/admin-source-add.jpg) |

| 编辑采集源（分类绑定） | 采集中心 |
| --- | --- |
| ![编辑采集源](docs/screenshots/admin-source-edit.jpg) | ![采集中心](docs/screenshots/admin-collect.jpg) |

| 视频库 | 分类管理 |
| --- | --- |
| ![视频库](docs/screenshots/admin-videos.jpg) | ![分类管理](docs/screenshots/admin-categories.jpg) |

| 页面布局 | 播放器管理 |
| --- | --- |
| ![页面布局](docs/screenshots/admin-layout.jpg) | ![播放器管理](docs/screenshots/admin-playsources.jpg) |

| 弹幕设置 | 采集日志 |
| --- | --- |
| ![弹幕设置](docs/screenshots/admin-danmaku.jpg) | ![采集日志](docs/screenshots/admin-logs.jpg) |

| 用户管理 | 邀请码管理 |
| --- | --- |
| ![用户管理](docs/screenshots/admin-users.jpg) | ![邀请码管理](docs/screenshots/admin-invite.jpg) |

| 用户组 | 编辑用户组（二级弹窗） |
| --- | --- |
| ![用户组](docs/screenshots/admin-groups.jpg) | ![编辑用户组](docs/screenshots/admin-group-edit.jpg) |

| 添加用户组（二级弹窗） | 删除用户组（选择迁移用户组） |
| --- | --- |
| ![添加用户组](docs/screenshots/admin-group-add.jpg) | ![删除用户组](docs/screenshots/admin-group-delete.jpg) |

| 播放历史（二级弹窗） | 系统设置 |
| --- | --- |
| ![播放历史](docs/screenshots/admin-user-history.jpg) | ![系统设置](docs/screenshots/admin-settings.jpg) |

## 功能一览

### 前台
- 首页：Bento 便当盒布局（2×2 主推荐位 + 2×1 宽卡 + 1×1 小卡 + 数据卡）、热门推荐、最近更新、分类影片模块；模块顺序与显示可在后台自定义。
- 分类页：父子分类导航、子分类切换、排序（最近更新 / 最多播放 / 评分最高）、分页。
- 详情页：海报、评分、分类、年份、地区、语言、状态、导演、主演、线路列表、选集入口、剧情简介、相关推荐。
- 播放页：m3u8 播放（本地 hls.js 优先，Safari 原生 HLS）、多线路切换、上下集、选集侧栏、自动下一集倒计时、线路失败自动切换下一条、投屏 / 分享 / 复制地址。
- 弹幕：播放器内弹幕渲染与开关，工具栏可开 / 关弹幕；后台可配置弹幕总开关、默认开关、弹幕源、缓存时间、字号、速度、透明度、同屏数量、显示类型与屏蔽词。
- 播放记录：登录用户自动记录每部影片的线路、集数与播放进度，支持暂停 / 切换 / 关闭页面时保存进度，再次点击「继续观看」自动定位到上次进度；播放记录列表支持单条删除。
- 账号中心：登录后点击头像或用户名，可修改密码（新密码两次输入）和修改用户名，并显示当前用户组。
- 搜索页：按片名 / 演员 / 导演搜索；搜索框支持下拉广告词。
- 访客与权限：未登录用户的播放与浏览权限由后台「访客」用户组控制；默认可浏览首页、分类、搜索、详情页，进入播放页弹出登录弹窗（登录 / 注册成功后留在当前播放页继续播放）；为访客组勾选可观看分类后，未登录可直接播放对应分类及子分类影片；取消勾选「允许游客访问除播放页外的内容」后，未登录访问首页、分类、搜索、详情等内容页统一跳转登录页。
- 注册与邀请码：注册需填写有效邀请码；支持后台为邀请码指定注册后的用户组。
- 应用内打开拦截：可拦截微信 / QQ / 支付宝内置浏览器访问并提示在浏览器中打开（后台可开关）。

### 后台
- 控制台：影片总量、已发布数量、今日新增、分类数、采集源状态、最近采集日志。
- 采集源管理：列表页顶部显示自动采集订阅链接，右上角「添加采集源」弹窗添加；支持编辑 / 停用 / 删除 / 测试连接 / 同步分类，支持 XML、JSON、自动识别、过滤词与附加参数；在「编辑采集源」页管理远程分类与本地分类的绑定关系。
- 采集中心：显示当前采集源的分类总数、已绑定数量，可点击「查看绑定详情」跳转到编辑采集源页；支持采集最近 24 小时 / 3 天 / 7 天 / 30 天更新、一键采集全部已绑定分类；支持手动搜索远程影片并单条采集；全宽实时采集控制台日志；一键采集全部由后台任务独立执行，关闭页面后继续运行，可随时停止，支持多个采集源同时执行。
- 视频库：搜索、按分类 / 来源筛选、批量上下架、批量删除、单条编辑、锁定（锁定后采集不覆盖）。
- 分类管理：多级分类、排序、展开 / 折叠、可搜索父级分类下拉；列表按一级分类分组配色，子级沿用所属一级色系并逐级变淡、相邻行颜色交替；编辑分类移动到其他分类下时联动迁移影片数据与采集源绑定；删除分类支持迁移影片或连带删除；影片数按自身与所有子分类汇总显示。
- 页面布局：首页推荐位、首页模块显示与顺序、顶部导航卡片、搜索框下拉广告、导航栏公告、首页弹窗公告（富文本，保存时白名单过滤）、播放页播放器下方公告、应用内打开拦截开关。
- 播放源管理：线路编码（from）、名称、排序、状态；支持导入苹果CMS播放器导出文件并自动识别编码格式。
- 弹幕设置：弹幕总开关与显示参数、屏蔽词。
- 采集日志：采集页码、新增 / 更新 / 跳过数量与说明，支持实时刷新与清空。
- 用户管理：用户列表、搜索、添加 / 编辑 / 启停用 / 删除、最大登录设备数、账号到期时间、播放历史查看、在线设备查看与部分设备强制下线、强制下线全部设备。
- 用户组：列表右上角「添加用户组」弹窗填写名称即可创建；点击「编辑」在二级弹窗中设置名称、按分类卡片勾选可观看范围与默认用户组（访客组另有「允许游客访问除播放页外的内容」开关）；系统自带「访客」（ID=1）与「普通会员」（ID=2，默认用户组）不可删除；删除普通用户组时在弹窗中选择要将组内用户迁移到的目标用户组。
- 邀请码管理：在「用户管理 → 邀请码管理」弹窗中创建、启停、删除邀请码，可设置可用次数与注册后用户组。
- 系统设置：站点名称、副标题、页脚版权、Logo 上传（自动同步 favicon）、后台入口修改、伪静态开关与规则、对外接口开关与分页、多管理员管理。
- 自动采集：`cron.php` 支持宝塔计划任务定时调用，按采集源订阅链接定时采集。

### 对外接口
- 苹果CMS v10 兼容 JSON / XML 接口：`/api.php/provide/vod/?ac=list|videolist&t=&pg=&h=&wd=&ids=&from=&at=xml`
- 可在后台「系统设置 → 对外接口」关闭或调整每页数量。

## 环境要求

- PHP 8.0+（推荐 8.0 ~ 8.2）
- 扩展：`pdo_mysql`、`curl`、`dom`、`mbstring`、`json`、`openssl`、`simplexml`（宝塔 PHP 默认自带）
- 数据库：MySQL 5.7+ / MariaDB 10.2+
- 需保证 `include/`、`assets/` 目录可写（供安装写入配置和上传 Logo）
- 生产环境建议禁止外网直接访问 `/include/`、`/views/`、`/data/`、`/install/`、`/admin/inc.php`

## 目录结构

```
/
├─ index.php              前台入口
├─ api.php                对外采集接口（JSON / XML，苹果CMS v10 协议）
├─ cron.php               定时采集入口（宝塔计划任务访问 URL）
├─ task_worker.php        后台采集任务执行器
├─ 404.html               独立 404 页面
├─ .htaccess              Apache 伪静态规则
├─ include/
│  ├─ bootstrap.php       引导：配置、会话、安全头、核心加载
│  ├─ db.php              MySQL 连接、建表与初始化数据
│  ├─ dbconfig.php        数据库连接配置（安装时写入）
│  ├─ functions.php       通用函数（设置、分类、播放地址解析、组件、安全校验）
│  ├─ users.php           前台用户、会话、用户组、播放历史
│  ├─ collector.php       采集核心：请求、解析 XML/JSON、分类匹配、入库合并
│  └─ danmaku.php         弹幕解析与缓存
├─ views/                 前台页面模板
├─ admin/                 后台管理（登录、控制台、采集源、采集中心、视频库、分类、页面布局、播放源、弹幕设置、日志、用户、用户组、系统设置、AJAX）
├─ assets/                前台 / 后台 CSS、JS、SVG 图标（含本地 hls.min.js）
├─ data/                  保留目录（禁止外网访问）
├─ install.php            安装入口（安装完成后请删除）
├─ install/               安装向导程序与资源（安装完成后建议删除）
├─ README.md              项目说明
└─ README.txt             安装包说明
```

## 下载与安装部署

### 下载安装包

1. 打开本仓库的 **Releases** 页面，下载最新版本的安装压缩包（例如 `QzlwCMS V1.0.zip`）。
2. 在宝塔面板「网站」中添加 PHP 站点（PHP 8.0+），并把压缩包上传到网站根目录后解压；解压后网站根目录应直接能看到 `index.php`、`install.php`、`admin/`、`views/`、`include/` 等文件和目录（不要多套一层文件夹）。
3. 在宝塔面板「数据库」中创建 MySQL 数据库并记录数据库名、账号、密码。
4. 浏览器访问站点域名，未安装时会自动跳转到 `install.php`；也可直接访问 `http://域名/install.php`。
5. 按安装向导完成 4 步：
   - 第 1 步 环境检测：PHP 版本、扩展与目录写权限检测；
   - 第 2 步 数据库配置：填写数据库连接信息并测试连接；
   - 第 3 步 管理员与采集源：**由安装者自行设置后台管理员账号、密码以及后台入口名称**，按需勾选系统预置采集源；
   - 第 4 步 确认安装：写入 `include/dbconfig.php`、建表、写入管理员与采集源，随后自动采集选中采集源的最近 24 小时数据（不导入任何测试影片）。
6. 安装完成后：
   - 前台地址：`/`
   - 后台地址：`/安装时设置的后台入口/`（例如入口填写 `admin` 则为 `/admin/`）
   - 请立即删除安装入口文件 `install.php`，建议同时删除 `install/` 目录；
   - 安装锁文件为 `include/install.lock`，请勿删除；
   - 管理员账号与密码仅由安装者设置，程序无默认账号密码；安装后可在「系统设置 → 管理员管理」中增删改管理员或重置密码；
   - 前台注册需要邀请码，请在后台「用户管理 → 邀请码管理」中自行创建。

### 伪静态配置

系统默认开启伪静态，前台地址形如 `/detail/19.html`、`/play/19-lzm3u8-0.html`、`/list/1.html`。

Nginx（宝塔：网站 → 设置 → 伪静态）粘贴以下规则并保存：

```nginx
rewrite ^/list/([0-9]+)(?:-([0-9]+))?\.html$ /index.php?p=category&id=$1&page=$2 last;
rewrite ^/detail/([0-9]+)\.html$ /index.php?p=detail&id=$1 last;
rewrite ^/play/([0-9]+)(?:-([A-Za-z0-9_-]+)-([0-9]+))?\.html$ /index.php?p=play&id=$1&from=$2&ep=$3 last;
rewrite ^/search\.html$ /index.php?p=search last;
rewrite ^/login\.html$ /index.php?p=login last;
rewrite ^/register\.html$ /index.php?p=register last;
rewrite ^/logout\.html$ /index.php?p=logout last;
```

Apache 直接使用根目录自带的 `.htaccess`。如暂未配置伪静态规则，可在后台「系统设置 → 伪静态设置」关闭伪静态。

### 宝塔 Nginx 安全配置建议

在站点配置中禁止直接访问内部目录与敏感文件：

```nginx
location ^~ /include/ { return 404; }
location ^~ /views/   { return 404; }
location ^~ /data/    { return 404; }
location ^~ /install/ { return 404; }
```

## 添加采集源与采集

1. 后台 → 采集源 → 点击右上角「添加采集源」，在二级弹窗中填写名称与采集接口地址（例如量子 m3u8、芒果资源、吉吉资源、天涯资源、无尽资源等）。
2. 添加时系统会拉取远程分类并按同名 / 别名 / 包含关系自动匹配本地分类并完成绑定；未匹配或需要调整的分类，在「采集源 → 编辑/绑定」中手动绑定或一键新建本地分类并绑定。
3. 采集中心支持：
   - 采集最近 24 小时 / 3 天 / 7 天 / 30 天的更新；
   - 一键采集全部（采集当前采集源所有已绑定分类的全部分页，后台任务持续运行，可关闭页面或手动停止）；
   - 搜索远程影片并手动采集单条；
   - 全宽采集控制台实时显示采集日志与结果统计；顶部显示当前采集源的分类总数与已绑定数量，点击「查看绑定详情」可进入编辑采集源页调整绑定。
4. 采集按「名称 + 分类」去重：新片入库，老片按线路合并更新（同线路更新播放地址，新线路追加），并记录采集日志。
5. 未绑定本地分类的远程分类不会被采集。

## 定时自动采集

每个采集源提供可复制的订阅链接，格式如下：

```
/cron.php?token=系统自动生成的token&source=采集源ID&hours=24&pages=2
```

- `token`：后台系统设置自动生成并保存在 `settings` 表；
- `source`：采集源 ID，`all` 或 `0` 表示全部启用的采集源；
- `hours`：采集最近 N 小时更新，默认 24；
- `pages`：每个源最多采集页数，默认 2；
- `mode`：`today`（默认）/ `all` / `cat`（配合 `t=远程分类ID`）；
- `format=json`：输出 JSON 结果。

将订阅链接添加到宝塔面板「计划任务 → 访问 URL」即可定时执行。

## 采集协议说明（苹果CMS v10 兼容）

- 列表 / 分类：`base_url?ac=list&pg=1` → `class` 分类列表（JSON 带 `type_pid`）
- 详情列表：`base_url?ac=videolist&pg=N&t=远程分类ID&h=24`
- XML 播放地址：`<dl><dd flag="lzm3u8"><![CDATA[第01集$https://.../index.m3u8#第02集$...]]></dd></dl>`
- JSON 播放地址：`vod_play_from=$$$`、`vod_play_url=$$$`、`vod_play_server`、`vod_play_note`
- 多线路以 `$$$` 分隔，单线路多集以 `#` 分隔，每集格式为 `名称$链接`
- 过滤词：片名命中 `filter_words` 的条目跳过；无播放地址的条目跳过；`param` 可追加原始查询参数

> 系统只保存接口返回的文本数据（元信息、播放地址、封面 URL），不下载任何图片或视频文件到本地。

## 安全说明

- 管理员账号与密码由安装者在安装时自行设置，程序不内置默认账号密码。
- 前后台账号体系完全隔离；用户密码、管理员密码均使用 `password_hash` 加密存储。
- 表单与 AJAX 请求带 CSRF 令牌校验；登录 / 注册带失败次数限流。
- 首页弹窗公告等富文本内容按 DOM 白名单过滤；输出统一转义。
- Logo 上传校验真实图片类型并禁止 SVG；上传目录禁止脚本执行。
- 采集与弹幕请求仅允许 http/https 公网地址，拦截内网 / 本机地址。
- 建议安装后立即删除 `install.php` 与 `install/` 目录，并配置 HTTPS。
