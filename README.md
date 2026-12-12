<div align="center">

# Wordpowered

**一个简洁、轻量的 PHP 博客系统**

[![PHP](https://img.shields.io/badge/PHP-%E2%89%A58.0-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-%E2%89%A58.0-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![License](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Release](https://img.shields.io/badge/Release-v1.19.1-orange.svg)](https://github.com/likeweixue/wordpowered/releases)

风格类似 WordPress，采用 **PHP 8.0+ / MySQL 8.0+** 技术栈，零外部依赖（无 Composer），开箱即用。

由 **WorkBuddy** **Trae**与 **likeweixue** 联合开发

</div>

---

## ✨ 功能特性

### 前台
- 内置 4 套主题：**默认**（菜单栏 + 轮播图 + 文章列表）、**清越**（冷调青绿、模块化首页、写作热力图）、**双栏**（左侧文章 + 右侧作者/分类/标签模块）、**单栏**（朋友圈风格，背景图 + 头像 + 时间倒序）
- 模块化首页：轮播图、文章列表、瀑布流、作者卡片、分类、标签云、写作热力图，可在后台自由排序
- 文章阅读、分类归档、标签归档、年月归档、独立页面
- 全文搜索、暗色 / 明亮模式切换、顶部栏吸顶
- 评论系统（支持审核）、说说、留言板、友情链接
- 多级下拉菜单：整宽 Mega Menu 面板，鼠标在导航项与面板之间移动不会中断
- 商城模块（可选开启）：商品、订单、促销、售后服务

### 后台（Cloudflare 风格 UI）
左侧菜单分组：

| 分组 | 菜单项 |
|------|--------|
| **仪表盘** | 仪表盘（文章、用户、评论、浏览量统计 + 快速操作面板） |
| **内容** | 文章、评论、说说、留言板、分类、标签、页面、附件、勋章、友情链接 |
| **商店** | 全局、商品、订单、用户、促销、售后服务 |
| **外观** | 主题（含前台实时预览画廊）、菜单 |
| **系统** | 概述、系统设置、插件、用户管理、备份 |

个人中心（`self=1`）为普通用户提供精简版菜单，仅显示自己的仪表盘、文章、评论与说说。

### 文章管理
- 列表页内置快捷操作，全部 AJAX 提交、无需整页刷新
  - 「编辑」直接打开该文章的**发布设置弹窗**：分类、标签、摘要、封面、评论状态、发布时间
  - 点击**分类单元格**弹出分类面板，一键切换分类
  - 封面缩略图悬停放大，右上角三点菜单支持上传 / 附件库 / 链接 / 删除；空封面点击「+」同样弹出选择面板
  - 公开 / 私密（眼睛按钮）、取消发布、删除均即时生效并原位更新状态
- 草稿与已发布分离：已发布文章的改动先进入草稿字段，不影响线上版本
- 自动保存 + 保存状态指示灯（红/绿呼吸灯）

### 编辑器
- 四种编辑模式一键切换：**富文本**（所见即所得）、**Markdown**、**BBCode**、**易文本**
- 工具栏支持字号、字体颜色、背景高亮、图片选中拖拽、选中文字浮动工具栏
- 侧栏大纲 / 档案 / 预览三个标签，边缘可拖拽调宽并记忆
- 「大预览」：保存后打开真实前台页面，可切换 PC / iPad / 移动端，管理员可预览草稿，预览不计浏览量
- 「历史版本」：手动保存或发布时记录版本，支持任意两版行级差异对比，自动保存不产生版本

### 权限体系
| 角色 | 权限 |
|------|------|
| `admin` 管理员 | 全部权限 |
| `editor` 编辑 | 内容 + 商店 + 外观 + 系统设置 |
| `author` 作者 | 仅管理自己的文章，可上传附件与管理评论 |
| `subscriber` 普通用户 | 后台仅显示个人中心相关内容 |

---

## 📸 界面预览

| 首页 | 分类页面 |
|:---:|:---:|
| ![首页](https://img.seedvault.cn/i/2026/12/12/17970671413616b1d11879a70c264.png) | ![分类页面](https://img.seedvault.cn/i/2026/12/12/17970671734616b1d11a748821264.png) |

| 归档页面 | 留言板页面 |
|:---:|:---:|
| ![归档页面](https://img.seedvault.cn/i/2026/12/12/17970672009976b1d11c31e8b4264.png) | ![留言板页面](https://img.seedvault.cn/i/2026/12/12/17970672364696b1d11e658f00264.png) |

| 个人中心 | 管理中心 |
|:---:|:---:|
| ![个人中心](https://img.seedvault.cn/i/2026/12/12/17970673103756b1d1230c0a70264.png) | ![管理中心](https://img.seedvault.cn/i/2026/12/12/17970673465146b1d1254ae9ea264.png) |


---

## 🚀 快速开始

### 环境要求
- PHP >= 8.0（需启用 `pdo_mysql`、`mysqli`、`mbstring` 扩展）
- MySQL >= 8.0 或 MariaDB >= 10.3

### 方式一：Docker 部署（推荐）

```bash
# 克隆项目
git clone https://github.com/likeweixue/wordpowered.git
cd wordpowered

# 启动（首次会自动构建镜像、拉取 MySQL）
docker compose up -d

# 浏览器访问 http://localhost:8090/install/ 完成安装
```

> 安装完成后会自动写入 `install/.lock`，安装向导随即返回 403，无需手动删除 `install/` 目录。

### 方式二：传统部署

**两种入口方式，任选其一：**

| 入口目录（Document Root） | 说明 |
|---|---|
| **项目根目录（推荐）** | 无需在面板额外设置「入口目录」，和 WordPress 一样上传即用。根目录 `index.php` 会自动处理安装跳转与前台路由。安全性由 `.htaccess` / Nginx 黑名单保障。 |
| `public/` 目录 | 白名单方式，只有 `public/` 内的文件可被访问，隔离更彻底，但需要在面板把「网站入口」设为 `public`。 |

1. 将项目上传到服务器，确保 `config/`、`public/uploads/`、`backups/` 目录可写。
2. 将站点根目录指向**项目根目录**（或 `public/`）。
   - **Apache**：已内置 `.htaccess`（含敏感目录 403 与目录列表关闭），需开启 `mod_rewrite` 与 `AllowOverride All`。
   - **Nginx**：参考 `nginx.conf.example`，其中已包含 `config/`、`app/`、`backups/`、`storage/`、`.git`、`.env`、`Dockerfile`、`*.sql`、`*.md` 等敏感路径的 404 规则。
3. 浏览器访问 `http://你的域名/install/`，按提示填写数据库信息、站点名称、管理员账号即可完成安装。
4. 安装完成后 `install/.lock` 自动生成，安装向导失效；如需重装，删除 `install/.lock` 与 `config/config.php` 即可。

---

## 📁 目录结构

```
Wordpowered/
├── app/                  # 核心代码
│   ├── bootstrap.php     # 启动文件
│   ├── Core/             # 核心类库（DB、Auth、Csrf、View、Upload、Markdown）
│   ├── Models/           # 数据模型
│   └── Helpers/          # 辅助函数
├── admin/                # 后台
│   ├── index.php         # 后台入口
│   ├── login.php         # 登录页
│   ├── controllers/      # 后台控制器
│   ├── includes/         # 布局
│   └── assets/           # 静态资源
├── config/               # 配置（安装后生成 config.php）
├── install/              # 安装向导（安装后请删除）
├── public/               # 前台入口与上传目录
│   ├── index.php         # 前台入口
│   └── uploads/          # 上传文件
├── themes/               # 主题
│   ├── default/          # 默认主题
│   ├── qingyue/          # 清越主题
│   ├── twocol/           # 双栏主题
│   └── moments/          # 单栏主题
├── backups/              # 数据库备份
├── docs/                 # 项目文档
├── Dockerfile            # Docker 镜像定义
├── docker-compose.yml    # Docker Compose 编排
└── nginx.conf.example    # Nginx 配置示例
```

---

## 🔒 安全特性

- **SQL 注入防护**：PDO 预处理语句
- **XSS 防护**：`htmlspecialchars` 统一转义
- **CSRF 防护**：所有表单携带令牌校验
- **密码安全**：`password_hash` / `password_verify` 加密
- **文件上传安全**：扩展名白名单、随机文件名、大小限制
- **敏感路径防护**：内置 `.htaccess` 与 `nginx.conf.example` 黑名单，屏蔽 `config/`、`app/`、`backups/`、`storage/`、`.git`、`.env`、备份与说明文件
- **安装向导锁定**：安装完成后写入 `install/.lock`，向导立即返回 403

---

## 🎨 主题开发

主题通过 `theme.json` 注册，放入 `themes/` 目录即可在后台「主题」中启用。

```json
{
    "name": "My Theme",
    "slug": "my-theme",
    "description": "我的主题",
    "author": "Your Name",
    "version": "1.0.0"
}
```

主题需包含模板文件：`header.php`、`footer.php`、`home.php`、`single.php`、`archive.php`、`page.php`、`style.css`。

---

## 📝 更新日志

详见 [CHANGELOG.md](CHANGELOG.md)。

## 📄 许可证

本项目基于 [MIT License](LICENSE) 开源。
