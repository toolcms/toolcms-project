-- TOOLCMS 卸载：删除 TOOLCMS 核心安装脚本创建的全部数据表
-- 表清单与 install.sql 的 CREATE TABLE 一一对应；表不存在时跳过
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `toolcms_article_tag`;
DROP TABLE IF EXISTS `toolcms_articles`;
DROP TABLE IF EXISTS `toolcms_categories`;
DROP TABLE IF EXISTS `toolcms_comment_likes`;
DROP TABLE IF EXISTS `toolcms_comments`;
DROP TABLE IF EXISTS `toolcms_field_values`;
DROP TABLE IF EXISTS `toolcms_fields`;
DROP TABLE IF EXISTS `toolcms_models`;
DROP TABLE IF EXISTS `toolcms_category_index`;
DROP TABLE IF EXISTS `toolcms_pages`;
DROP TABLE IF EXISTS `toolcms_roles`;
DROP TABLE IF EXISTS `toolcms_tags`;
DROP TABLE IF EXISTS `toolcms_user_histories`;
DROP TABLE IF EXISTS `toolcms_user_likes`;
DROP TABLE IF EXISTS `toolcms_user_roles`;
DROP TABLE IF EXISTS `toolcms_users`;

SET FOREIGN_KEY_CHECKS = 1;
