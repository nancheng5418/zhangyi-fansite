# 张译 · 译家人（MySQL 5.7 版）

演员张译的介绍页 + 影迷社区 + 个人中心 + 管理后台。纯 PHP + MySQL 5.7，上传即用，不需要 Composer、Node 或命令行。

## 功能

**前台**

- 首页：黑白人物主视觉、代表作品、最新动态
- 演员档案、作品年表（23 部，可筛选，每部带「在线观看」官方平台入口）、荣誉簿（12 项）
- **张译图集**：写真 / 剧照 / 红毯 / 路演 4 个分类共 37 张（路演含 2026 年 10 月《神探之痕迹》西安、天津、重庆、深圳站观众大合影与西安台上），前端展示走 WebP 压缩预览（`preview/`，最长边 1400；列表缩略图 480），打开大图先秒显预览、再后台换成原图（省流量/2G/3G 网络不换），下载走 `download.php` 给的才是原图；`/assets/img/gallery/` 已配 30 天浏览器缓存，也可按分类打包下载
- 影迷社区：发帖（5 个话题）、点赞、回应、删自己的帖、作品投票
- **登录 / 注册合并**：一个入口，邮箱 + 图形验证码 → 6 位邮箱验证码 → 已注册直接登录，新邮箱继续设昵称和密码
- 备用入口：昵称 + 密码登录，同样需要图形验证码
- **个人中心**：改昵称（历史帖子/回应同步）、上传头像、改密码、看自己的帖子/回应/点赞数
- 发帖与回应经过 **AI + 本地规则审核**，拦截血腥、色情、暴力、自残、仇恨、违法交易

**后台 `/admin/`**

- 仪表盘：用户、帖子、回应、点赞、今日新帖、今日/昨日/近 7 天/累计请求、访问趋势、社区 AI 状态、拦截数、AI/邮件状态、MySQL 版本
- 帖子管理：筛选、隐藏、恢复、删除（连带回应与点赞）；每条帖子下方可折叠展开全部回应，并可直接删除单条回应
- 回应管理：搜索、删除
- 用户管理：头像、邮箱、发帖/回应/获赞/点赞统计；封禁可选 1 / 3 / 7 / 30 / 90 天、永久或自定义解封时间，到期自动解封，封禁期间前台顶部和个人中心显示解封时间
- 审核记录：来源（AI/本地）、类别、原因、删除、清空
- 邮件 / AI 设置：邮件方式（mail / SMTP / 测试）、SMTP 参数、发测试邮件；AI 接口、模型、Key、测试 AI
- **网站文件**：后台直接查看/编辑 PHP、CSS、JS、HTML、TXT、Markdown、JSON、SVG；保存前自动备份到 `storage/backups`，可一键恢复历史版本
- 账号设置：改后台密码
- **后台数据接口**：`admin/api.php`，可读统计/用户/帖子/回应/审核记录，可隐藏、删除、封禁

## 对外开放接口

前台 `api.php`、后台 `admin/api.php` 都是 JSON 接口，返回统一为 `{"ok":true,...}` 或 `{"ok":false,"error":"..."}`。
完整参数、返回示例见包内 **`接口说明.md`**。

前台读取接口（GET，免登录）：`site`、`stats`、`topics`、`posts`、`post`、`comments`、`search`、`user`、`works`、`honors`、`quotes`、`poll`、`me`、`health`。
前台写入接口（POST + `X-CSRF-Token`）：`send_code`、`verify_code`、`register`、`login`、`logout`、`create_post`、`comment`、`like`、`delete_post`、`delete_comment`、`update_profile`、`check_text`、`vote`。
后台接口（需管理员登录）：`stats`、`users`、`posts`、`comments`、`moderation`、`files`、`hide_post`、`show_post`、`delete_post`、`delete_comment`、`ban_user`、`unban_user`。

## 环境要求

| 项目 | 要求 |
| --- | --- |
| PHP | 7.4 – 8.3，需 `pdo_mysql`、`session`、`fileinfo`；SMTP 需要 `openssl` |
| MySQL | 5.7.34 或更高（按 5.7.34 语法编写） |
| 字符集 | `utf8mb4` / `utf8mb4_unicode_ci` |
| 目录权限 | 根目录可写（安装时生成 `config.php`）；`uploads/avatars`、`storage` 可写 |
| 邮件 | PHP `mail()` 或任意 SMTP（QQ 邮箱、163、企业邮箱） |

## 在 KSWeb（安卓手机）上跑

KSWeb 可以选 PHP 8.2 + MySQL 5.7.34，能直接跑这套站。完整图文步骤见包内 `KSWeb部署步骤.txt`，最短流程：

1. KSWeb 里启动 Apache（推荐，能读 `.htaccess`）或 Lighttpd（端口 8080）、PHP、MySQL 5.7.34（端口 3306）。
2. 整包解压到 KSWeb 的 htdocs 根目录，确保根目录直接有 `index.php`。
3. 手机浏览器打开 `http://127.0.0.1:8080/install.php`，数据库填 `127.0.0.1 / 3306 / zhangyi / root / 空密码`。
4. 安装完删 `install.php`、`upgrade.php`、`check.php`。
5. 进后台「邮件 / AI 设置」配 SMTP 和 AI Key；手机必须联网。

同一 Wi-Fi 下，电脑用 `http://手机IP:8080` 访问。手机卡网络没有公网 IP，外网访问需要内网穿透。

## 部署六步

1. 主机面板创建 MySQL 5.7 数据库，字符集 `utf8mb4`，记下地址、端口、库名、账号、密码。
2. 全部文件上传到网站根目录。
3. 打开 `https://你的域名/install.php`，填数据库与管理员信息，点“开始安装”。
4. 安装完成立刻删除 `install.php`。
5. 登录后台 →「邮件 / AI 设置」配邮件，点“发送测试”确认能收到；需要 AI 审核就填接口与 Key，不填则只用本地敏感词。
6. 打开 `check.php` 自检，全绿后删除 `check.php`。

## 域名与 HTTPS（域名托管在 DNSPod）

本项目不使用 Cloudflare，域名解析全部在 DNSPod（腾讯云）里完成：

1. DNSPod 控制台 → 你的域名 → 记录管理 → 添加记录：主机记录 `zy`，类型 `A`，记录值填服务器公网 IP，TTL 600，保存。
2. 等 1–10 分钟，用 `ping zy.你的域名` 看是否解析到该 IP。
3. HTTPS 证书在服务器面板里申请，不要靠第三方代理：
   - 宝塔面板：网站 → 设置 → SSL → Let's Encrypt，一键申请后勾选「强制 HTTPS」。
   - 命令行：用 `certbot --nginx -d zy.你的域名`，或 `acme.sh` 签证书再手动配到站点。
   - KSWeb 手机自建站没有公网 IP 时，先做内网穿透，再按穿透服务商给的域名配证书。
4. 如果打开是 502 / 无法访问，按顺序查：域名是否解析到正确 IP、80/443 是否放行、Web 服务与 PHP-FPM 是否在跑、站点根目录是否指到本套源码（里面要有 `index.php`）。
5. 解析生效后，把 `config.php` 里的站点地址、后台邮件里的站点链接改成新域名，避免验证码邮件里的链接还是旧地址。

## 从旧版升级

已装过早期 MySQL 版（没有头像、验证码、设置表）时：

1. 先备份数据库和 `uploads/avatars`。
2. 新版文件覆盖上传，保留原 `config.php`。
3. 打开 `https://你的域名/upgrade.php`，点“升级数据库结构”。
4. 看到完成提示后删除 `upgrade.php`，再跑 `check.php`。

升级只加字段和表，不删用户、帖子、管理员。旧用户邮箱为空时仍可用“昵称 + 密码”登录。

## 基础安全防护

- **邮箱白名单**：只允许常用邮箱域名，临时邮箱和自定义域名不能发验证码。当前包括 QQ / Foxmail / 163 / 126 / yeah / 新浪 / 搜狐 / 139 / 189 / 21CN / 阿里云 / Gmail / Outlook / Hotmail / iCloud / Yahoo / Proton / AOL / GMX / Zoho / Yandex / Mail.ru 等；`vip.163.com`、`vip.126.com`、`vip.qq.com` 也在名单内。名单在 `inc/security.php` 顶部，可按需增加。
- **发送与尝试限流**：同一邮箱 60 秒一次、1 小时 5 次、24 小时 10 次；同一 IP 1 小时最多 15 次；验证码错误 5 次作废。登录、注册、发帖、回应、点赞、投票另有 IP + 账号双维度限流，换 Cookie 不能绕过。
- **安全响应头**：`X-Content-Type-Options`、`X-Frame-Options`、`Referrer-Policy`、`Permissions-Policy`、CSP；HTTPS 下自动加 HSTS，并去掉 `X-Powered-By`。
- **会话加固**：Cookie 仅 HttpOnly + SameSite=Lax；HTTPS 下自动 Secure；登录后重建 Session ID；前台 7 天不活跃失效，后台 12 小时不活跃退出。
- **CSRF**：所有改数据表单和 API 写操作都校验 CSRF Token；退出登录只接受 POST。
- **上传**：头像只接受 JPG/PNG/GIF/WebP，`getimagesize` + `finfo` 双校验，随机文件名，`uploads/avatars` 禁止执行 PHP。
- **目录保护**：根目录 `.htaccess` 关闭目录列表、禁止直接访问 `config.php` 和说明文档；`storage/`、`uploads/avatars/` 各自有 `.htaccess`。这些规则在 Apache 生效；KSWeb 用 Lighttpd 时不读 `.htaccess`，正式站建议选 Apache。
- **错误信息**：默认关闭 `display_errors`，不把 PHP 报错和路径打给访客；需要调试时在 `config.php` 加 `define('ZY_DEBUG', true);`。
- **安全日志**：限流、临时邮箱拦截等事件写入 `storage/security.log`（最多约 1MB，自动轮转），不记录密码和验证码。

## 登录 / 注册流程

```
邮箱 + 图形验证码
      ↓
发送 6 位验证码（10 分钟有效、一次性、限频）
      ↓
验证验证码
      ├── 邮箱已注册 → 直接登录
      └── 新邮箱     → 设置昵称 + 密码 → 注册并登录
```

- 图形验证码为纯 PHP SVG，不依赖 GD；字母不区分大小写。
- 邮箱域名必须在白名单内；临时邮箱、自己搭的域名邮箱会被拒绝。
- 验证码只存 HMAC 哈希，不存明文；错误 5 次作废。
- 同一邮箱 60 秒一次、1 小时 5 次、24 小时 10 次；同一 IP 1 小时 15 次。
- 测试模式（`mail_mode=log`）会把验证码直接显示在登录页，**仅供本地调试，上线必须改掉**。

## 头像

- 个人中心上传，支持 JPG / PNG / GIF / WebP，≤2MB、≤5000px。
- 服务端用 `getimagesize` + `finfo` 双重校验，随机文件名，禁止 PHP 执行。
- 存储于 `uploads/avatars/`，社区帖子、回应、页头、后台用户列表都会显示。
- 改昵称会同步更新该用户历史帖子与回应的 `author_name`。

## AI 审核

- 先跑本地敏感词（血腥、色情、暴力、自残、仇恨、违法），命中直接拒绝，不调用接口。
- 本地通过后，若后台启用 AI，则调用 OpenAI 兼容 `chat/completions`，要求模型返回 JSON：`{"allow":...,"category":...,"reason":...}`。
- 接口超时/报错/返回异常时自动退回本地规则，正常内容仍可发布。
- 被拦截内容写入 `moderation_logs`，后台可查来源、类别、原因，可删除或清空。
- 支持 DeepSeek、OpenAI、硅基流动、火山方舟等兼容接口；部分服务商用“接入点 ID”当模型名。

## 社区 AI 自动发帖

后台「邮件 / AI 设置」底部可开关。默认每 30 分钟检查一次，每次随机取 50%–75% 的概率决定发不发；命中后优先调用上面配置的 OpenAI 兼容接口生成一条影迷口吻短帖，接口没配或调用失败则从本地文案池取，保证不发空帖。

- 触发方式是页面访问后的懒执行（`fastcgi_finish_request`），不需要服务器 cron，也不会拖慢访客；
- 状态存在 `storage/ai_post_state.json`（下一次检查时间、最近发过的文案），多请求并发有文件锁，只会发一条；
- 发帖身份是后台设置的昵称（默认「译家人·放映室」），写入 `posts` 表，`user_id=0`；
- 每天最多发多少条、检查间隔、概率上下限都可后台改，默认日上限 36 条。

## 网站请求次数

`inc/stats.php` 在每次前台 PHP 请求时给 `site_stats` 表当天计数 +1（后台操作、静态资源不计）。后台仪表盘显示今日、昨日、近 7 天、累计请求和 7 天柱状趋势。表由 `inc/bootstrap.php` 首次访问自动创建，老库无需手动升级。

## 目录结构

```
├── index.php              首页
├── profile.php            演员档案
├── works.php              作品年表
├── honors.php             荣誉簿
├── community.php          影迷社区
├── login.php              登录 / 注册（邮箱验证码合并入口）
├── account.php            个人中心（昵称 / 头像 / 密码）
├── logout.php             退出
├── api.php                JSON 接口（社区 + 认证）
├── captcha.php            SVG 图形验证码
├── install.php            安装向导（装完删除）
├── upgrade.php            旧库结构升级（升级后删除）
├── check.php              环境自检（装完删除）
├── config.sample.php      配置模板
├── inc/
│   ├── bootstrap.php      会话、工具函数、验证码、数据库入口
│   ├── security.php       安全响应头、会话加固、限流、邮箱白名单
│   ├── db.php             PDO MySQL 连接与友好报错
│   ├── data.php           作品 / 荣誉 / 台词 / 话题 / 投票项
│   ├── schema.php         建表、示例数据、默认设置、旧库升级
│   ├── settings.php       settings 键值读写
│   ├── auth.php           邮箱验证码、限流、登录态
│   ├── mailer.php         mail() / SMTP / 测试日志
│   ├── moderation.php     本地敏感词 + AI 审核
│   ├── header.php         前台页头
│   └── footer.php         前台页脚
├── admin/
│   ├── inc.php            后台鉴权、布局、分页、提示
│   ├── login.php          管理员登录
│   ├── logout.php         管理员退出
│   ├── index.php          仪表盘
│   ├── posts.php          帖子管理
│   ├── comments.php       回应管理
│   ├── users.php          用户管理
│   ├── user.php           用户详情（资料、统计、最近帖子/回应）
│   ├── moderation.php     审核记录
│   ├── config.php         邮件 / AI 设置
│   ├── files.php          网站文件管理（编辑 + 自动备份/恢复）
│   └── settings.php       账号设置（改密码）
├── uploads/avatars/       用户头像（需可写）
├── storage/               测试邮件日志、文件备份（需可写）
└── assets/
    ├── style.css
    ├── admin.css
    ├── app.js
    └── img/
```

## 数据表（11 张）

| 表 | 说明 |
| --- | --- |
| `users` | 前台用户；`email` 可空且唯一；`avatar` 头像相对路径；`status=0` 停用 |
| `admins` | 后台管理员，与前台账号独立 |
| `posts` | 帖子，`status=0` 后台隐藏 |
| `comments` | 回应 |
| `post_likes` | 点赞，唯一键 `(post_id, user_id)` |
| `poll_votes` | 作品投票，唯一键 `(item, user_id)` |
| `settings` | 站点设置键值对（邮件、AI、验证码密钥） |
| `email_codes` | 邮箱验证码哈希、过期、尝试次数、IP |
| `moderation_logs` | 被拦截内容、来源、类别、原因 |
| `feedback` | 意见反馈，含设备指纹与处理状态 |
| `site_stats` | 按天累计的前台请求次数，主键 `day` |

全部 InnoDB + `utf8mb4_unicode_ci`。

## 安全设计

- PDO 预处理，关闭模拟预处理；所有输出 `htmlspecialchars`
- 密码 `password_hash`（bcrypt），不存明文
- 所有写接口要求 `X-CSRF-Token`，失败 419
- 后台所有表单 POST + CSRF，退出也要 POST
- 登录失败 6 次锁 10 分钟；邮箱验证码限频 + 错误次数上限
- 图形验证码一次性、5 分钟过期，错误也作废
- 邮箱验证码只存 HMAC 哈希，验证成功立即标记 used
- 头像多重 MIME/图片校验、随机文件名、上传目录禁执行 PHP
- 审核 Key / SMTP 密码存数据库，不写进代码；`config.php` 不入包
- 网站文件管理仅允许白名单文本文件，拒绝 `..`、绝对路径和越界路径；`config.php`、安装/升级脚本、后台登录与核心引导文件不开放编辑
- 文件保存前强制备份到 `storage/backups`（默认不可通过网址访问），恢复前也会再备份当前版本

## 备份与迁移

```bash
mysqldump -u 用户名 -p 数据库名 > zhangyi-$(date +%F).sql
mysql -u 用户名 -p 数据库名 < zhangyi-2026-11-29.sql
```

同时备份 `uploads/avatars/`。换服务器：上传文件 → 导入 SQL → 修改 `config.php` 数据库信息。

## 常见问题

**收不到验证码**
后台「邮件 / AI 设置」点“发送测试”。QQ/163 的 SMTP 密码填授权码，不是登录密码；端口 465 配 SSL，587 配 STARTTLS。再看垃圾邮件箱。

**登录页直接显示验证码**
邮件方式还是“测试模式”。改成 PHP mail() 或 SMTP 后保存。

**头像传不上去**
`uploads/avatars` 不存在或不可写。建目录并设 755/775。

**AI 测试失败**
检查接口地址、模型名、Key 和外网访问。火山方舟等平台模型名要填接入点 ID。

**后台登录提示账号密码不对**
后台管理员是安装时单独创建的，不能用前台账号登录。

**中文乱码**
数据库、表、连接都必须是 `utf8mb4`。

## 已验证

真实 **MySQL 5.7.34**（严格模式）+ PHP 8.1：

- 安装建表、9 表结构、示例数据、管理员、`config.php`
- 邮箱验证码注册、已注册邮箱直接登录、备用密码登录、图形验证码、限流、错误次数
- 改昵称同步历史帖子/回应、头像上传（合法图片通过、PHP 伪装被拒）
- 正常发帖/回应通过；血腥暴力内容被本地规则拦截并写入审核记录
- 模拟 OpenAI 兼容接口：AI 拦截生效；接口不可达时自动回退本地规则
- 本地模拟 SMTP 服务器：SMTP 明文协议发信成功（含 AUTH LOGIN、DATA）
- 后台邮件 / AI 设置、审核记录、帖子/用户管理、改密、退出
- 旧库升级：补 `avatar`、`email` 改可空 + 唯一索引、补 3 张新表

真实 QQ/163 发信与真实 DeepSeek/OpenAI 调用需要部署者填自己的授权码/Key，会产生实际发送与 token 费用。

## 意见反馈
- 入口在每页右下角「意见反馈」浮标，只对已登录用户开放。
- 不再手填邮箱和称呼：邮箱取账号绑定邮箱（页面脱敏显示），称呼取用户名。
- 频率限制：同一 IP + 同一设备指纹 10 分钟内只能提交 1 条；设备指纹由前端 Canvas / UA / 屏幕参数生成，后端校验格式，缺失时用 UA + IP 兜底。
- 站长在「后台 → 反馈」查看并回信到该邮箱。
