/*
 Navicat Premium Data Transfer

 Source Server         : 159.75.104.212
 Source Server Type    : MySQL
 Source Server Version : 80036
 Source Host           : 159.75.104.212:3306
 Source Schema         : base_webman

 Target Server Type    : MySQL
 Target Server Version : 80036
 File Encoding         : 65001

 Date: 29/04/2025 16:40:00
*/

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------
-- Table structure for toolcms_article_tag
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_article_tag`;
CREATE TABLE `toolcms_article_tag`  (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识',
  `article_id` int unsigned NOT NULL COMMENT '内容ID',
  `tag_id` int NOT NULL COMMENT '标签ID',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `uk_model_content_tag`(`model_key`, `article_id`, `tag_id`) USING BTREE,
  INDEX `tag_id`(`tag_id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 2 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '内容标签关联表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for toolcms_user_likes
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_user_likes`;
CREATE TABLE `toolcms_user_likes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL COMMENT '用户ID',
  `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识',
  `article_id` int unsigned NOT NULL COMMENT '内容ID',
  `created_at` timestamp(0) NULL DEFAULT NULL COMMENT '创建时间',
  `updated_at` timestamp(0) NULL DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE INDEX `uk_user_model_content`(`user_id`, `model_key`, `article_id`)
) ENGINE = InnoDB AUTO_INCREMENT = 11 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '用户收藏表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for toolcms_user_histories
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_user_histories`;
CREATE TABLE `toolcms_user_histories` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL COMMENT '用户ID',
  `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识',
  `article_id` int unsigned NOT NULL COMMENT '内容ID',
  `view_count` int NOT NULL DEFAULT 1 COMMENT '浏览次数',
  `updated_at` timestamp(0) NULL DEFAULT NULL COMMENT '最后浏览时间',
  `created_at` timestamp(0) NULL DEFAULT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`),
  INDEX `idx_user_model_content`(`user_id`, `model_key`, `article_id`)
) ENGINE = InnoDB AUTO_INCREMENT = 11 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '用户浏览历史表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for toolcms_articles
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_articles`;
CREATE TABLE `toolcms_articles`  (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '文章标题',
  `slug` varchar(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '文章别名(URL)',
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '文章内容',
  `summary` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '文章摘要',
  `thumb` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '缩略图',
  `category_id` int NOT NULL DEFAULT 0 COMMENT '分类ID',
  `tags` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '标签',
  `views` int NOT NULL DEFAULT 0 COMMENT '浏览量',
  `likes` int NOT NULL DEFAULT 0 COMMENT '点赞数',
  `is_top` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否置顶',
  `is_recommend` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否推荐',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态 0隐藏 1显示',
  `sort` int NOT NULL DEFAULT 0 COMMENT '排序值',
  `seo_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'SEO标题',
  `seo_keywords` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'SEO关键词',
  `seo_description` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'SEO描述',
  `theme` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '内容模板，留空跟随主题默认',
  `domain` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '绑定域名或URL，留空跟随站点',  
  `title_en` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '英文标题',
  `slug_en` varchar(180) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '英文别名',
  `created_at` timestamp(0) NULL DEFAULT NULL COMMENT '创建时间',
  `updated_at` timestamp(0) NULL DEFAULT NULL COMMENT '更新时间',
  `user_id` int NOT NULL DEFAULT 0 COMMENT '发布者ID',
  `type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '文章类型，1markdown,2html',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `category_id`(`category_id`) USING BTREE,
  INDEX `status`(`status`) USING BTREE,
  INDEX `is_top`(`is_top`) USING BTREE,
  INDEX `is_recommend`(`is_recommend`) USING BTREE,
  INDEX `user_id`(`user_id`) USING BTREE,
  UNIQUE INDEX `uk_slug`(`slug`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 18 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '文章表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for toolcms_comment_likes
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_comment_likes`;
CREATE TABLE `toolcms_comment_likes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int unsigned NOT NULL COMMENT '用户ID',
  `comment_id` int unsigned NOT NULL COMMENT '评论ID',
  `article_id` int unsigned NOT NULL COMMENT '内容ID',
  `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识',
  `created_at` timestamp(0) NULL DEFAULT NULL COMMENT '创建时间',
  `updated_at` timestamp(0) NULL DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE INDEX `user_comment`(`user_id`, `comment_id`),
  INDEX `idx_model_content`(`model_key`, `article_id`)
) ENGINE = InnoDB AUTO_INCREMENT = 11 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '评论点赞表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for toolcms_categories
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_categories`;
CREATE TABLE `toolcms_categories`  (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '分类名称',
  `slug` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '分类别名',
  `parent_id` int NOT NULL DEFAULT 0 COMMENT '父级ID',
  `description` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '分类描述',
  `thumb` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '缩略图',
  `sort` int NOT NULL DEFAULT 0 COMMENT '排序值',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态 0隐藏 1显示',
  `seo_title` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'SEO标题',
  `seo_keywords` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'SEO关键词',
  `seo_description` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT 'SEO描述',
  `theme` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '栏目模板，留空跟随主题默认',
  `domain` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '绑定域名或URL，留空跟随站点',  
  `name_en` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '英文名称',
  `slug_en` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '英文别名',
  `description_en` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '英文描述',
  `created_at` timestamp(0) NULL DEFAULT NULL COMMENT '创建时间',
  `updated_at` timestamp(0) NULL DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `slug`(`slug`) USING BTREE,
  INDEX `parent_id`(`parent_id`) USING BTREE,
  INDEX `status`(`status`) USING BTREE,
  UNIQUE INDEX `name`(`name`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 14 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '分类表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for toolcms_comments
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_comments`;
CREATE TABLE `toolcms_comments`  (
  `id` bigint UNSIGNED NOT NULL AUTO_INCREMENT,
  `content` text CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '评论内容',
  `user_id` bigint UNSIGNED NOT NULL COMMENT '用户ID',
  `article_id` bigint UNSIGNED NOT NULL COMMENT '内容ID',
  `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识',
  `parent_id` bigint UNSIGNED NOT NULL DEFAULT 0 COMMENT '父评论ID',
  `status` tinyint UNSIGNED NOT NULL DEFAULT 0 COMMENT '状态 0-待审核 1-已审核',
  `created_at` timestamp(0) NULL DEFAULT NULL,
  `updated_at` timestamp(0) NULL DEFAULT NULL,
  `likes` int UNSIGNED NULL DEFAULT 0 COMMENT '点赞数',
  PRIMARY KEY (`id`) USING BTREE,
  INDEX `user_id`(`user_id`) USING BTREE,
  INDEX `article_id`(`article_id`) USING BTREE,
  INDEX `idx_model_content`(`model_key`,`article_id`),
  INDEX `parent_id`(`parent_id`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 1 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '评论表' ROW_FORMAT = Dynamic;

-- ----------------------------
-- Table structure for toolcms_tags
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_tags`;
CREATE TABLE `toolcms_tags`  (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL COMMENT '标签名称',
  `slug` varchar(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '标签别名',
  `description` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '标签描述',
  `count` int NOT NULL DEFAULT 0 COMMENT '文章数量',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态 0隐藏 1显示',
  `sort` int NOT NULL DEFAULT 0 COMMENT '排序值',
  `created_at` timestamp(0) NULL DEFAULT NULL COMMENT '创建时间',
  `updated_at` timestamp(0) NULL DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE INDEX `slug`(`slug`) USING BTREE,
  INDEX `status`(`status`) USING BTREE,
  UNIQUE INDEX `name`(`name`) USING BTREE
) ENGINE = InnoDB AUTO_INCREMENT = 4 CHARACTER SET = utf8mb4 COLLATE = utf8mb4_general_ci COMMENT = '标签表' ROW_FORMAT = Dynamic;


-- ----------------------------
-- 内容模型注册表与分类 slug 全局索引
-- 每个模型使用独立内容表/分类表；分类 slug 全局唯一，内容 URL 不需要模型前缀
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_category_index`;
DROP TABLE IF EXISTS `toolcms_models`;
CREATE TABLE `toolcms_models` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(32) NOT NULL COMMENT '模型标识',
  `name` varchar(60) NOT NULL COMMENT '模型名称',
  `content_table` varchar(64) NOT NULL COMMENT '内容表',
  `category_table` varchar(64) NOT NULL COMMENT '分类表',
  `is_default` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否默认模型',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '0停用 1启用',
  `sort` int(11) NOT NULL DEFAULT '0',
  `icon` varchar(60) DEFAULT NULL,
  `list_template` varchar(120) DEFAULT NULL,
  `detail_template` varchar(120) DEFAULT NULL,
  `category_template` varchar(120) DEFAULT NULL,
  `config` text,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_key` (`key`),
  UNIQUE KEY `uk_content_table` (`content_table`),
  UNIQUE KEY `uk_category_table` (`category_table`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='内容模型注册表';

CREATE TABLE `toolcms_category_index` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(100) NOT NULL,
  `model_key` varchar(32) NOT NULL,
  `category_id` int(10) unsigned NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`),
  UNIQUE KEY `uk_model_category` (`model_key`,`category_id`),
  KEY `idx_model` (`model_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='分类 slug 全局索引';

INSERT IGNORE INTO `toolcms_models`
(`key`,`name`,`content_table`,`category_table`,`is_default`,`status`,`sort`,`icon`,`created_at`,`updated_at`)
VALUES ('article','文章','toolcms_articles','toolcms_categories',1,1,0,'layui-icon-file',NOW(),NOW());

-- ----------------------------
-- 字段：字段定义表 + 字段值表
-- 字段定义支持固定对象与动态模型对象（content:<key> / category:<key>）
-- frontend 列：0 前台不显示 / 1 前台只读 / 2 前台允许用户自行编辑
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_field_values`;
DROP TABLE IF EXISTS `toolcms_fields`;
CREATE TABLE `toolcms_fields` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `object` varchar(64) NOT NULL DEFAULT 'article' COMMENT '作用对象：global/category/article/page/tag/comment/user 或 content:<key> / category:<key>',
  `name` varchar(64) NOT NULL COMMENT '字段标识，英文/下划线，同对象内唯一',
  `label` varchar(100) NOT NULL COMMENT '字段名称',
  `type` varchar(30) NOT NULL DEFAULT 'text' COMMENT '字段类型',
  `options` text COMMENT '配置项 JSON：选项/列数/步长/数据源等',
  `default_value` text COMMENT '默认值',
  `tip` varchar(255) DEFAULT NULL COMMENT '填写提示',
  `required` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否必填',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序，越小越靠前',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 启用 0 停用',
  `frontend` tinyint(1) NOT NULL DEFAULT 0 COMMENT '前台用户中心：0 不显示 1 只读 2 可编辑',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `object_name` (`object`,`name`),
  KEY `object` (`object`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='自定义字段定义表';

CREATE TABLE `toolcms_field_values` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `field_id` int(10) unsigned NOT NULL,
  `object` varchar(64) NOT NULL DEFAULT 'article',
  `object_id` bigint(20) unsigned NOT NULL DEFAULT 0 COMMENT '全局字段固定为 0',
  `value` longtext COMMENT '字段值，多值/多列以 JSON 存储',
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `field_object` (`field_id`,`object_id`),
  KEY `object_object_id` (`object`,`object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='自定义字段值表';

-- ----------------------------
-- Table structure for toolcms_pages
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_pages`;
CREATE TABLE `toolcms_pages` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL COMMENT '页面标题',
  `slug` varchar(180) NOT NULL COMMENT '页面别名（URL）',
  `content` longtext COMMENT '页面内容',
  `summary` varchar(500) DEFAULT NULL COMMENT '页面摘要',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0隐藏 1显示',
  `sort` int(11) NOT NULL DEFAULT 0 COMMENT '排序，数值越大越靠前',
  `seo_title` varchar(255) DEFAULT NULL COMMENT 'SEO标题',
  `seo_keywords` varchar(255) DEFAULT NULL COMMENT 'SEO关键词',
  `seo_description` varchar(500) DEFAULT NULL COMMENT 'SEO描述',
  `theme` varchar(120) DEFAULT NULL COMMENT '单页模板，留空跟随主题默认',
  `domain` varchar(255) DEFAULT NULL COMMENT '绑定域名或URL，留空跟随站点',  
  `type` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 Markdown 2 HTML',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `slug` (`slug`),
  KEY `status_sort` (`status`,`sort`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='单页表';

-- ----------------------------
-- 统一用户 / 角色权限
-- ----------------------------
DROP TABLE IF EXISTS `toolcms_user_roles`;
DROP TABLE IF EXISTS `toolcms_users`;
DROP TABLE IF EXISTS `toolcms_roles`;

CREATE TABLE `toolcms_roles` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL COMMENT '角色名称',
  `description` varchar(255) DEFAULT NULL COMMENT '角色说明',
  `permissions` text COMMENT '权限标识，逗号分隔；* 表示全部权限',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0停用 1启用',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='TOOLCMS 角色表';

CREATE TABLE `toolcms_users` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(50) NOT NULL COMMENT '登录账号',
  `nickname` varchar(60) NOT NULL DEFAULT '' COMMENT '昵称',
  `password` varchar(255) NOT NULL COMMENT '密码哈希',
  `sex` tinyint(1) NOT NULL DEFAULT 0 COMMENT '0未知 1男 2女',
  `avatar` varchar(255) DEFAULT NULL,
  `email` varchar(128) DEFAULT NULL,
  `mobile` varchar(16) DEFAULT NULL,
  `level` tinyint NOT NULL DEFAULT 0,
  `birthday` date DEFAULT NULL,
  `money` decimal(10,2) NOT NULL DEFAULT 0.00,
  `score` int NOT NULL DEFAULT 0,
  `last_time` datetime DEFAULT NULL COMMENT '最后登录时间',
  `last_ip` varchar(50) DEFAULT NULL,
  `join_time` datetime DEFAULT NULL COMMENT '注册时间',
  `join_ip` varchar(50) DEFAULT NULL,
  `token` varchar(50) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0禁用 1正常',
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `username` (`username`),
  KEY `email` (`email`),
  KEY `mobile` (`mobile`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='TOOLCMS 统一用户表：所有账号共用，角色决定后台身份';

CREATE TABLE `toolcms_user_roles` (
  `user_id` int unsigned NOT NULL,
  `role_id` int unsigned NOT NULL,
  PRIMARY KEY (`user_id`, `role_id`),
  KEY `role_id` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='用户角色关联表；有角色即拥有对应后台权限';

-- ----------------------------
-- 默认全局字段：站点地址与常用联系信息
-- 只建字段定义，不写值；安装后在「字段设置 → 全局」填写
-- ----------------------------
INSERT IGNORE INTO `toolcms_fields`
(`object`, `name`, `label`, `type`, `options`, `default_value`, `tip`, `required`, `sort`, `status`, `frontend`, `created_at`, `updated_at`)
VALUES
('global', 'domain', '网站域名', 'text', '{"group":"默认组"}', '', '只填协议和域名，如 https://www.example.com；不要带 /app/toolcms 或栏目路径。用于 canonical、og:url 等绝对链接，不决定首页入口', 0, 10, 1, 0, NOW(), NOW()),
('global', 'icp', '备案号', 'text', '{"group":"默认组"}', '', '页脚备案信息，如 赣ICP备xxxxxxxx号', 0, 20, 1, 0, NOW(), NOW()),
('global', 'contact_email', '联系邮箱', 'text', '{"group":"默认组"}', '', '对外展示的联系邮箱', 0, 30, 1, 0, NOW(), NOW()),
('global', 'contact_phone', '联系电话', 'text', '{"group":"默认组"}', '', '对外展示的联系电话', 0, 40, 1, 0, NOW(), NOW()),
('global', 'contact_wechat', '微信号', 'text', '{"group":"默认组"}', '', '对外展示的微信号', 0, 50, 1, 0, NOW(), NOW()),
('global', 'contact_address', '联系地址', 'textarea', '{"group":"默认组"}', '', '对外展示的联系地址', 0, 60, 1, 0, NOW(), NOW());

SET FOREIGN_KEY_CHECKS = 1;

