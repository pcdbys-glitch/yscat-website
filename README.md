# 影视猫 yscat.cc 新站原型

> 旧站 yscat.cc 准备弃用重做。本仓库只维护 **yscat.cc 自己的入口引导落地页**；ysmao.cc 主站不在改造范围内。

## 当前进度

- [x] 技术栈：静态 HTML / CSS / 原生 JS（无构建、无框架）
- [x] 视觉风格：深色影院氛围风（暗色背景 + 红蓝氛围光晕 + 红色主色）
- [x] 模块化拆分：头部导航 / Hero / 横向封面墙 / 词条标签 / 分类卡片 / 页脚
- [x] 导航不带搜索框；搜索框只在 Hero 与搜索页
- [x] 封面横向滑动排列，卡片悬停上浮 + 海报微缩放 + 阴影
- [x] 封面墙自动匀速滚动，悬停/触摸/手动滚轮暂停，内容不足一屏不滚动
- [x] 不内置影片数据：首页封面仅由用户点击记录（localStorage）填充
- [x] 搜索：只按剧名提示；空结果给出提示；关键词不回写 URL history
- [x] yscat 自有详情页 `xq.html`：海报/评分/演员/简介 + 进入播放按钮跳主站，不做选集分集
- [x] SEO：meta/canonical/OG/结构化数据/sitemap/robots 整套基础
- [x] 后台管理原型 `admin.html`：登录占位 + 概览 / 站点设置 / 分类与词条 / 账号与数据，数据 localStorage 模拟（纯前端演示，未接后端）
- [x] 搜索人机验证：后台可开关、切换 CaptchaLa / VAPTCHA 并填前端标识；提交链路为「空词拦截 → 过验证取票据 → 带票据请求接口」，服务端二次校验归后端

## 目录结构

```
yscat-website/
├── index.html          # 落地页（最近浏览封面墙 + 猜你喜欢 + 分类）
├── search.html         # 搜索结果页（noindex,follow，不参与收录）
├── xq.html             # 自有详情页（无选集，结构化数据占位）
├── admin.html          # 后台管理原型（noindex,follow，登录占位 + 本地数据模拟）
├── robots.txt         # 爬虫抓取规则 + sitemap 指向
├── sitemap.xml        # 站点地图（详情页上线后由后端按 id 补全）
├── assets/
│   ├── css/style.css   # 按模块分区的样式
│   └── js/
│       ├── app.js      # 渲染 / 浏览记录 / 首页·搜索页·详情页逻辑
│       └── admin.js    # 后台原型：本地存储 / 面板切换 / 表单与统计
└── README.md
```

## 数据结构（对齐后续接口）

```js
{ id: Number, title: String, pic: String(海报地址), rate: String, cast: String, desc: String(简介) }
```

## SEO 策略

### 已落地（原型阶段）

- **可收录页面**：首页、详情页 `index / follow`；搜索结果页 `noindex,follow`，避免参数页/重复页被抓取。
- **meta 标签**：每页独立 `title` / `description` / `keywords`，`canonical` 指向正式域名 `https://yscat.cc/`。
- **结构化数据（JSON-LD）**：首页 `WebSite` + `Organization` + 站点内搜索动作；详情页 `Movie/TVSeries` + 面包屑 `BreadcrumbList`（接入接口后由后端注入真实字段）。
- **语义化 HTML**：`header / nav / main / section / footer`，每页唯一 `h1`，板块用 `h2`，图片带 `alt`，固定分类为静态可抓取内链。
- **静态结构**：导航、分类链接为可直接抓取的静态内链，无 JS 时仍可访问；站点描述集中在 TDK 与结构化数据。
- **抓取规则**：`robots.txt` 放行首页与详情页、屏蔽搜索页与 `?q=` 参数页；`sitemap.xml` 列出首页，详情页上线后补全。

### 上线前必须补齐（后端 / 部署侧）

- **详情页静态化 / SSR**：标题、简介、演员、海报必须在爬虫可读取的 HTML 中输出，不能只靠前端 JS 注入；每条详情对应独立、稳定的 URL。
- **sitemap 补全**：后端按影片 id 批量把详情页加入 `sitemap.xml`，并提交到百度 / 谷歌站长平台。
- **canonical 与绝对地址**：正式部署后把 `https://yscat.cc/` 替换为真实域名；详情页 canonical 带对应 `id`。
- **图片可收录**：海报使用稳定可访问的图片地址并带 `alt`；避免用过期图床或 Base64 内嵌大图。
- **内链与更新**：分类、相关推荐互相链接；内容持续更新，保证首页与详情页 `changefreq` 合理。
- **站长平台**：在百度搜索资源平台、Google Search Console 验证站点并提交 sitemap，监测收录与索引量。

## 安全与收录说明（原型阶段）

- **前端不是安全边界**：关键词清洗、限流、高频刷词拦截必须在后端接口做；前端仅做输入限长与提示。
- **人机验证**：前端按需加载 CaptchaLa / VAPTCHA SDK，收集通过票据随搜索请求上送；**后端必须向厂商服务端二次校验票据**，前端票据不可信。AppSecret、风控阈值、接口限流在后端配置，后台原型只填 App Key / VID 等前端标识。
- **URL 不回写搜索词**：提交搜索只更新页面状态，不把关键词写入 `location`，避免改 URL 反复刷结果。
- **蜘蛛友好（渐进增强）**：无 JS 时导航、分类链接仍可访问；搜索结果页不主动由 URL 关键词触发，避免蜘蛛抓取大量参数结果页。
- 详情页数据原型阶段取自本地最近浏览记录；接入接口后按 `id` 拉取详情，「进入播放」跳转主站详情页。

## 本地预览

```bash
python3 -m http.server 8080
```
