# Wordpowered 后台界面规范

本文记录后台通用界面约定，新增页面时请优先复用已有样式，保持视觉统一。

## 表头菜单（Tabs）

同一页面内需要切换分组时（如「系统设置」的各设置页、「迁移」的来源选择），统一使用表头菜单：

- 菜单栏背景为浅灰 `#f5f5f5`，底部一条分隔线
- 当前选中项为白色背景，并加轻微阴影，与灰色菜单栏形成区分
- 未选中项文字为次要灰色，悬停时加深
- 菜单栏横向排列，不换行；窄屏下可横向滚动
- 暗色模式下菜单栏为深灰，选中项使用卡片背景色

### 结构示例

```html
<div class="card">
    <div class="theme-tabs">
        <a href="?page=settings&tab=site" class="theme-tab active">站点设置</a>
        <a href="?page=settings&tab=article" class="theme-tab">文章设置</a>
        <a href="?page=settings&tab=mail" class="theme-tab">邮箱设置</a>
    </div>

    <!-- 当前选中项的内容 -->
</div>
```

- `.theme-tabs`：菜单栏容器，放在 `.card` 顶部时会自动贴合卡片边缘
- `.theme-tab`：单个菜单项，当前项追加 `.active`
- 菜单项可以是 `<a>` 链接，也可以是 `<button type="button">`

### 使用约定

1. 后续后台页面的顶部切换菜单一律复用 `.theme-tabs` / `.theme-tab`，不再新造卡片或按钮组样式。
2. 菜单项数量建议 2–9 个，文案保持简短；超出时依赖横向滚动。
3. 选中项由服务端渲染 `.active`（如 `?tab=`、`?source=`），刷新后仍能定位到当前分组。
4. 暗色模式样式已统一在 `html.dark-mode .theme-tabs` 中，无需在页面内单独覆盖。

当前使用位置：系统设置（`?page=settings&tab=...`）、迁移（`?page=migrate&source=...`）。

## 表单控件（Flarum 风格）

后台文字类表单统一采用 Flarum `FormControl` 的视觉规范。这里的圆角是表单控件自身的例外，不改变后台面板、卡片和按钮的直角规范。

### 适用范围

- `text`、`password`、`email`、`number`、`url`、`search` 类型的 `input`
- `select`、`textarea`
- 需要独立复用时，可给控件添加 `.FormControl` 类；登录页即采用此类
- 文件、颜色、日期时间、复选框、开关、滑块以及编辑器标题等已有专用样式的控件不强行套用

### 视觉参数

| 项目 | 浅色模式 | 暗色模式 |
| --- | --- | --- |
| 默认背景 | `#e8ecf0` | `#262c34` |
| 默认文字 / 占位文字 | `#667f99` | `#9aa7b5` |
| 聚焦背景 | 面板背景色（浅色为白色） | 面板背景色 |
| 聚焦边框 | `var(--cf-control-focus-border)`（`#93a8bb`） | `var(--cf-control-focus-border)`（`#7590a8`） |
| 边框 | 默认 `2px solid transparent`，聚焦时显示主题色 | 同左 |
| 圆角 | `4px` | `4px` |
| 高度 | 单行控件 `36px`，多行文本自适应 | 同左 |
| 内边距 | `8px 13px` | `8px 13px` |
| 字号 | 默认 `13px`，窄屏（≤767px）`16px` | 同左 |
| 行高 | `1.5` | `1.5` |

### 状态约定

1. 默认状态使用柔和的灰蓝填充和透明边框，不添加阴影。
2. 聚焦时背景切换为面板背景，文字变为正常正文色，边框使用柔和的灰蓝色 `--cf-control-focus-border`，不使用纯黑边框或彩色光晕。
3. 占位符使用控件文字色并保持 `opacity: 1`，避免浏览器自动淡化到难以辨认。
4. 禁用和只读控件使用 `opacity: .5`；禁用控件同时显示禁止光标。
5. 控件过渡仅包含边框、背景和文字颜色，时长 `150ms`，不要加入缩放或位移动画。
6. 已有的紧凑搜索框、标签创建框、文章标题等专用组件可以覆盖高度、边框或背景，但不应重复创建另一套通用输入框风格。

### 结构示例

```html
<div class="form-group">
    <label for="username">用户名</label>
    <input class="FormControl" id="username" name="username" type="text"
           placeholder="请输入用户名" autocomplete="username" required>
</div>
```

通用后台页面直接复用 `admin/assets/css/admin.css` 中的表单选择器即可；独立页面（例如登录页）无法加载后台布局时，应复用同一组 `.FormControl` 参数，而不是另设相似但不同的颜色。
