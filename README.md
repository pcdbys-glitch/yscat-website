# 影视猫 yscat.cc 新站原型

> 旧站 yscat.cc 准备弃用重做。本仓库只维护 **yscat.cc 自己的入口引导落地页**；ysmao.cc 主站不在改造范围内，页面上的入口按钮、分类、搜索暂跳转至 ysmao.cc。

## 当前进度

- [x] 技术栈：静态 HTML / CSS / 原生 JS（无构建、无框架）
- [x] 视觉风格：深色影院氛围风（暗色背景 + 红蓝氛围光晕 + 红色主色）
- [x] 模块化拆分：头部导航 / Hero / 海报卡片 / 词条标签 / 分类卡片 / 页脚
- [x] 导航不带搜索框；搜索框只在 Hero 与搜索页
- [x] 首页热门区：海报封面卡片墙（海报图、标题、评分、集数、id）
- [x] 搜索页：关键词过滤 + 结果封面网格 + 空状态
- [x] 浏览记录：点击搜索结果条目后写入 localStorage，首页「最近浏览」用封面展示

## 目录结构

```
yscat-website/
├── index.html          # 落地页（热门封面墙 + 最近浏览 + 猜你喜欢 + 分类）
├── search.html         # 搜索结果页
├── assets/
│   ├── css/style.css   # 按模块分区的样式
│   └── js/app.js       # 数据模块 / 渲染模块 / 浏览记录 / 首页与搜索页逻辑
└── README.md
```

## 数据结构（对齐后续接口）

```js
{ id: Number, title: String, pic: String(海报地址), rate: String, ep: String, cast: String }
```

## 本地预览

直接用浏览器打开 `index.html`；或在目录下起静态服务：

```bash
python3 -m http.server 8080
```

## 边界说明

- 只重做 yscat.cc 落地页与搜索页；ysmao.cc 的页面、结构、数据均不改动。
- 详情页 `xq.html` 暂未实现，卡片链接先带 `id` 参数占位；后续接自有详情页再改。
- 海报图 `pic` 暂为空占位；接口接入后把真实海报地址填入即可。
