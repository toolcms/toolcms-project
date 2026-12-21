-- TOOLCMS 统一账号迁移：会员 + 后台账号 -> toolcms_users
-- 目标：一个用户表，角色决定是否可进后台；/api/article 等历史 user_id 引用保持有效。
-- 执行前请备份 toolcms_members / toolcms_admins / toolcms_admin_roles / toolcms_roles。
-- 本脚本不删除旧表，验收后再手动 DROP。

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS `toolcms_users` (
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

CREATE TABLE IF NOT EXISTS `toolcms_user_roles` (
  `user_id` int unsigned NOT NULL,
  `role_id` int unsigned NOT NULL,
  PRIMARY KEY (`user_id`, `role_id`),
  KEY `role_id` (`role_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='用户角色关联表；有角色即拥有对应后台权限';

START TRANSACTION;

-- 1) 会员按原 ID 迁入，前台文章/评论/收藏等历史引用不变。
--    旧会员状态 0=正常、1=禁用；统一后 1=正常、0=禁用。
INSERT INTO `toolcms_users`
(`id`,`username`,`nickname`,`password`,`sex`,`avatar`,`email`,`mobile`,`level`,`birthday`,`money`,`score`,`last_time`,`last_ip`,`join_time`,`join_ip`,`token`,`status`,`created_at`,`updated_at`)
SELECT
  m.`id`, m.`username`, COALESCE(NULLIF(m.`nickname`,''), m.`username`), m.`password`,
  CAST(m.`sex` AS UNSIGNED), m.`avatar`, m.`email`, m.`mobile`, m.`level`, m.`birthday`,
  m.`money`, m.`score`, m.`last_time`, m.`last_ip`, m.`join_time`, m.`join_ip`, m.`token`,
  CASE WHEN m.`status` = 0 THEN 1 ELSE 0 END, m.`created_at`, m.`updated_at`
FROM `toolcms_members` m
WHERE NOT EXISTS (SELECT 1 FROM `toolcms_users` u WHERE u.`username` = m.`username`);

-- 2) 后台账号续接在会员最大 ID 之后，避免与会员历史引用撞号。
CREATE TEMPORARY TABLE `_toolcms_admin_map` (`admin_id` int unsigned NOT NULL, `user_id` int unsigned NOT NULL, PRIMARY KEY (`admin_id`));

SET @toolcms_base := (SELECT COALESCE(MAX(`id`), 0) FROM `toolcms_users`);
SET @toolcms_seq := 0;

INSERT INTO `_toolcms_admin_map` (`admin_id`, `user_id`)
SELECT a.`id`, @toolcms_base + (@toolcms_seq := @toolcms_seq + 1)
FROM `toolcms_admins` a
WHERE NOT EXISTS (SELECT 1 FROM `toolcms_users` u WHERE u.`username` = a.`username`)
ORDER BY a.`id`;

INSERT INTO `toolcms_users`
(`id`,`username`,`nickname`,`password`,`sex`,`avatar`,`email`,`mobile`,`level`,`birthday`,`money`,`score`,`last_time`,`last_ip`,`join_time`,`join_ip`,`token`,`status`,`created_at`,`updated_at`)
SELECT
  mp.`user_id`, a.`username`, COALESCE(NULLIF(a.`nickname`,''), a.`username`), a.`password`,
  0, a.`avatar`, a.`email`, NULL, 0, NULL, 0.00, 0,
  a.`last_login_at`, a.`last_login_ip`, a.`created_at`, NULL, NULL,
  CASE WHEN a.`status` = 1 THEN 1 ELSE 0 END, a.`created_at`, a.`updated_at`
FROM `_toolcms_admin_map` mp
JOIN `toolcms_admins` a ON a.`id` = mp.`admin_id`;

-- 3) 后台角色绑定迁移到统一 pivot；按用户名兜底，避免后台账号改名/重名导致漏绑。
INSERT IGNORE INTO `toolcms_user_roles` (`user_id`, `role_id`)
SELECT u.`id`, ar.`role_id`
FROM `toolcms_admin_roles` ar
JOIN `toolcms_admins` a ON a.`id` = ar.`admin_id`
JOIN `toolcms_users` u ON u.`username` = a.`username`;

COMMIT;

SELECT 'migrated_users' AS step, COUNT(*) AS total FROM `toolcms_users`;
SELECT 'migrated_roles' AS step, COUNT(*) AS total FROM `toolcms_user_roles`;

-- 验收通过后再执行（保留旧表期间不要删）：
-- DROP TABLE `toolcms_admin_roles`;
-- DROP TABLE `toolcms_admins`;
-- DROP TABLE `toolcms_members`;
