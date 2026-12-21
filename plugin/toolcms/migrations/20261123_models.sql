SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `toolcms_models` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(32) NOT NULL COMMENT '模型标识',
  `name` varchar(60) NOT NULL COMMENT '模型名称',
  `content_table` varchar(64) NOT NULL COMMENT '内容表',
  `category_table` varchar(64) NOT NULL COMMENT '分类表',
  `is_default` tinyint(1) NOT NULL DEFAULT 0 COMMENT '是否默认模型',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0停用 1启用',
  `sort` int NOT NULL DEFAULT 0,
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='内容模型注册表';

INSERT IGNORE INTO `toolcms_models`
(`key`,`name`,`content_table`,`category_table`,`is_default`,`status`,`sort`,`icon`,`list_template`,`detail_template`,`category_template`,`config`,`created_at`,`updated_at`)
VALUES ('article','文章','toolcms_articles','toolcms_categories',1,1,0,'layui-icon-file','','','','',NOW(),NOW());

CREATE TABLE IF NOT EXISTS `toolcms_category_index` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `slug` varchar(100) NOT NULL,
  `model_key` varchar(32) NOT NULL,
  `category_id` int unsigned NOT NULL,
  `name` varchar(100) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_slug` (`slug`),
  UNIQUE KEY `uk_model_category` (`model_key`,`category_id`),
  KEY `idx_model` (`model_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='分类 slug 全局索引';

INSERT INTO `toolcms_category_index` (`slug`,`model_key`,`category_id`,`name`,`status`,`created_at`,`updated_at`)
SELECT c.`slug`,'article',c.`id`,c.`name`,c.`status`,NOW(),NOW()
FROM `toolcms_categories` c
WHERE c.`slug` IS NOT NULL AND c.`slug` <> ''
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`), `status`=VALUES(`status`), `updated_at`=NOW();

ALTER TABLE `toolcms_fields` MODIFY COLUMN `object` varchar(64) NOT NULL DEFAULT 'article' COMMENT '作用对象：固定对象或 content:模型 / category:模型';
ALTER TABLE `toolcms_field_values` MODIFY COLUMN `object` varchar(64) NOT NULL DEFAULT 'article';

ALTER TABLE `toolcms_article_tag` ADD COLUMN `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识' AFTER `article_id`;
UPDATE `toolcms_article_tag` SET `model_key`='article' WHERE `model_key`='' OR `model_key` IS NULL;
ALTER TABLE `toolcms_article_tag` DROP INDEX `article_tag`;
ALTER TABLE `toolcms_article_tag` ADD UNIQUE INDEX `uk_model_content_tag` (`model_key`,`article_id`,`tag_id`);

ALTER TABLE `toolcms_comments` ADD COLUMN `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识' AFTER `article_id`;
UPDATE `toolcms_comments` SET `model_key`='article' WHERE `model_key`='' OR `model_key` IS NULL;
ALTER TABLE `toolcms_comments` ADD INDEX `idx_model_content` (`model_key`,`article_id`);

ALTER TABLE `toolcms_user_likes` ADD COLUMN `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识' AFTER `user_id`;
UPDATE `toolcms_user_likes` SET `model_key`='article' WHERE `model_key`='' OR `model_key` IS NULL;
ALTER TABLE `toolcms_user_likes` DROP INDEX `user_article`;
ALTER TABLE `toolcms_user_likes` ADD UNIQUE INDEX `uk_user_model_content` (`user_id`,`model_key`,`article_id`);

ALTER TABLE `toolcms_user_histories` ADD COLUMN `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识' AFTER `user_id`;
UPDATE `toolcms_user_histories` SET `model_key`='article' WHERE `model_key`='' OR `model_key` IS NULL;
ALTER TABLE `toolcms_user_histories` DROP INDEX `user_article`;
ALTER TABLE `toolcms_user_histories` ADD INDEX `idx_user_model_content` (`user_id`,`model_key`,`article_id`);

ALTER TABLE `toolcms_comment_likes` ADD COLUMN `model_key` varchar(32) NOT NULL DEFAULT 'article' COMMENT '模型标识' AFTER `article_id`;
UPDATE `toolcms_comment_likes` SET `model_key`='article' WHERE `model_key`='' OR `model_key` IS NULL;
ALTER TABLE `toolcms_comment_likes` ADD INDEX `idx_model_content` (`model_key`,`article_id`);

ALTER TABLE `toolcms_articles`
  ADD COLUMN `title_en` varchar(255) DEFAULT NULL COMMENT '文章标题（英文）' AFTER `title`,
  ADD COLUMN `slug_en` varchar(180) DEFAULT NULL COMMENT '文章别名(URL)（英文）' AFTER `slug`;
UPDATE `toolcms_articles` a
LEFT JOIN `toolcms_field_values` v ON v.`field_id`=22 AND v.`object_id`=a.`id` AND v.`object`='article'
LEFT JOIN `toolcms_field_values` v2 ON v2.`field_id`=23 AND v2.`object_id`=a.`id` AND v2.`object`='article'
SET a.`title_en`=v.`value`, a.`slug_en`=v2.`value`;

ALTER TABLE `toolcms_categories`
  ADD COLUMN `name_en` varchar(100) DEFAULT NULL COMMENT '分类名称（英文）' AFTER `name`,
  ADD COLUMN `slug_en` varchar(100) DEFAULT NULL COMMENT '分类别名（英文）' AFTER `slug`,
  ADD COLUMN `description_en` varchar(500) DEFAULT NULL COMMENT '分类描述（英文）' AFTER `description`;
UPDATE `toolcms_categories` c
LEFT JOIN `toolcms_field_values` v ON v.`field_id`=19 AND v.`object_id`=c.`id` AND v.`object`='category'
LEFT JOIN `toolcms_field_values` v2 ON v2.`field_id`=20 AND v2.`object_id`=c.`id` AND v2.`object`='category'
LEFT JOIN `toolcms_field_values` v3 ON v3.`field_id`=21 AND v3.`object_id`=c.`id` AND v3.`object`='category'
SET c.`name_en`=v.`value`, c.`slug_en`=v2.`value`, c.`description_en`=v3.`value`;

UPDATE `toolcms_fields` SET `options`='{"source_table":"article","group":"英文","table_column":true,"model_column":true}' WHERE `id`=22;
UPDATE `toolcms_fields` SET `options`='{"source_table":"article","group":"英文","table_column":true,"model_column":true}' WHERE `id`=23;
UPDATE `toolcms_fields` SET `options`='{"source_table":"category","group":"英文","table_column":true,"model_column":true}' WHERE `id`=19;
UPDATE `toolcms_fields` SET `options`='{"source_table":"category","group":"英文","table_column":true,"model_column":true}' WHERE `id`=20;
UPDATE `toolcms_fields` SET `options`='{"source_table":"category","group":"英文","table_column":true,"model_column":true}' WHERE `id`=21;

DELETE FROM `toolcms_field_values` WHERE `field_id` IN (19,20,21,22,23);
