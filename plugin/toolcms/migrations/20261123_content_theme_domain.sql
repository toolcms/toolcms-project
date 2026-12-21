-- ----------------------------
-- 内容级模板 / 域名绑定
-- 分类、单页、文章三类内容各增加 theme、domain 两个原生字段
-- 可重复执行前请先确认列不存在；本脚本按一次性升级编写
-- ----------------------------
ALTER TABLE `toolcms_articles`
  ADD COLUMN `theme` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '内容模板，留空跟随主题默认' AFTER `slug`,
  ADD COLUMN `domain` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '绑定域名或URL，留空跟随站点' AFTER `theme`;

ALTER TABLE `toolcms_categories`
  ADD COLUMN `theme` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '栏目模板，留空跟随主题默认' AFTER `slug`,
  ADD COLUMN `domain` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '绑定域名或URL，留空跟随站点' AFTER `theme`;

ALTER TABLE `toolcms_pages`
  ADD COLUMN `theme` varchar(120) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '单页模板，留空跟随主题默认' AFTER `slug`,
  ADD COLUMN `domain` varchar(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NULL DEFAULT NULL COMMENT '绑定域名或URL，留空跟随站点' AFTER `theme`;

