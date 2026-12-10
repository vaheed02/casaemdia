-- Casa em Dia - estrutura de produção gerada em 2026-12-09 15:31

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `agendamentos` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `cliente_id` int unsigned NOT NULL,
  `prestador_id` int unsigned NOT NULL,
  `tipo_servico` enum('diarista','passeador','telhado','piscinas','jardins','hidraulico') COLLATE utf8mb4_general_ci NOT NULL,
  `endereco_id` int unsigned DEFAULT NULL,
  `data_servico` date NOT NULL,
  `hora_inicio` time NOT NULL,
  `duracao_horas` decimal(4,1) NOT NULL DEFAULT '4.0',
  `valor_total` decimal(10,2) NOT NULL,
  `comissao_percentual` decimal(5,2) NOT NULL DEFAULT '15.00',
  `comissao_valor` decimal(10,2) NOT NULL DEFAULT '0.00',
  `valor_prestador` decimal(10,2) NOT NULL DEFAULT '0.00',
  `status` enum('pendente','aceito','rejeitado','cancelado','em_andamento','aguardando_confirmacao','confirmado','pago') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pendente',
  `observacoes_cliente` text COLLATE utf8mb4_general_ci,
  `motivo_rejeicao` text COLLATE utf8mb4_general_ci,
  `aceito_em` datetime DEFAULT NULL,
  `iniciado_em` datetime DEFAULT NULL,
  `concluido_em` datetime DEFAULT NULL,
  `confirmado_em` datetime DEFAULT NULL,
  `pago_em` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `agendamentos_endereco_id_foreign` (`endereco_id`),
  KEY `cliente_id` (`cliente_id`),
  KEY `prestador_id` (`prestador_id`),
  KEY `status` (`status`),
  KEY `data_servico` (`data_servico`),
  CONSTRAINT `agendamentos_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `agendamentos_endereco_id_foreign` FOREIGN KEY (`endereco_id`) REFERENCES `enderecos` (`id`) ON DELETE CASCADE ON UPDATE SET NULL,
  CONSTRAINT `agendamentos_prestador_id_foreign` FOREIGN KEY (`prestador_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `avaliacoes` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `agendamento_id` int unsigned NOT NULL,
  `cliente_id` int unsigned NOT NULL,
  `prestador_id` int unsigned NOT NULL,
  `nota` tinyint unsigned NOT NULL,
  `comentario` text COLLATE utf8mb4_general_ci,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `agendamento_id` (`agendamento_id`),
  KEY `avaliacoes_cliente_id_foreign` (`cliente_id`),
  KEY `prestador_id` (`prestador_id`),
  CONSTRAINT `avaliacoes_agendamento_id_foreign` FOREIGN KEY (`agendamento_id`) REFERENCES `agendamentos` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `avaliacoes_cliente_id_foreign` FOREIGN KEY (`cliente_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `avaliacoes_prestador_id_foreign` FOREIGN KEY (`prestador_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `configuracoes` (
  `chave` varchar(80) COLLATE utf8mb4_general_ci NOT NULL,
  `valor` text COLLATE utf8mb4_general_ci,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`chave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `enderecos` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int unsigned NOT NULL,
  `titulo` varchar(60) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'Casa',
  `cep` varchar(10) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `logradouro` varchar(180) COLLATE utf8mb4_general_ci NOT NULL,
  `numero` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `complemento` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bairro` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `cidade` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `uf` char(2) COLLATE utf8mb4_general_ci NOT NULL,
  `principal` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `usuario_id` (`usuario_id`),
  CONSTRAINT `enderecos_usuario_id_foreign` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `migrations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `version` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `class` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `group` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `namespace` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `time` int NOT NULL,
  `batch` int unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `pagamentos` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `agendamento_id` int unsigned NOT NULL,
  `gateway` varchar(40) COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'mock',
  `gateway_ref` varchar(120) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `status` enum('pendente','autorizado','capturado','estornado','falhou') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'pendente',
  `valor_bruto` decimal(10,2) NOT NULL,
  `valor_comissao` decimal(10,2) NOT NULL DEFAULT '0.00',
  `valor_liquido_prestador` decimal(10,2) NOT NULL DEFAULT '0.00',
  `autorizado_em` datetime DEFAULT NULL,
  `capturado_em` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `mp_preference_id` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mp_payment_id` varchar(80) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `mp_status` varchar(40) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `checkout_url` varchar(500) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `payout_status` enum('nao_aplicavel','pendente','processando','pago','falhou') COLLATE utf8mb4_general_ci DEFAULT 'nao_aplicavel',
  `payout_ref` varchar(120) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `payout_em` datetime DEFAULT NULL,
  `payout_nota` text COLLATE utf8mb4_general_ci,
  `meta_json` text COLLATE utf8mb4_general_ci,
  PRIMARY KEY (`id`),
  UNIQUE KEY `agendamento_id` (`agendamento_id`),
  KEY `status` (`status`),
  CONSTRAINT `pagamentos_agendamento_id_foreign` FOREIGN KEY (`agendamento_id`) REFERENCES `agendamentos` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `perfis_prestador` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `usuario_id` int unsigned NOT NULL,
  `tipos_servico` varchar(180) COLLATE utf8mb4_general_ci NOT NULL COMMENT 'CSV: diarista,passeador,telhado,piscinas,jardins,hidraulico',
  `bio` text COLLATE utf8mb4_general_ci,
  `valor_diaria` decimal(10,2) NOT NULL DEFAULT '0.00',
  `valor_passeio` decimal(10,2) NOT NULL DEFAULT '0.00',
  `valor_telhado` decimal(10,2) NOT NULL DEFAULT '0.00',
  `valor_piscina` decimal(10,2) NOT NULL DEFAULT '0.00',
  `valor_jardim` decimal(10,2) NOT NULL DEFAULT '0.00',
  `valor_hidraulico` decimal(10,2) NOT NULL DEFAULT '0.00',
  `cidade` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `bairro` varchar(100) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `avaliacao_media` decimal(3,2) NOT NULL DEFAULT '0.00',
  `total_avaliacoes` int unsigned NOT NULL DEFAULT '0',
  `disponivel` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  `mp_email` varchar(180) COLLATE utf8mb4_general_ci DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `usuario_id` (`usuario_id`),
  CONSTRAINT `perfis_prestador_usuario_id_foreign` FOREIGN KEY (`usuario_id`) REFERENCES `usuarios` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!50503 SET character_set_client = utf8mb4 */;
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `nome` varchar(120) COLLATE utf8mb4_general_ci NOT NULL,
  `email` varchar(180) COLLATE utf8mb4_general_ci NOT NULL,
  `senha` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `telefone` varchar(20) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `role` enum('cliente','prestador','admin') COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'cliente',
  `ativo` tinyint(1) NOT NULL DEFAULT '1',
  `reset_token` varchar(64) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `token_expira` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT NULL,
  `updated_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `email` (`email`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

LOCK TABLES `configuracoes` WRITE;
/*!40000 ALTER TABLE `configuracoes` DISABLE KEYS */;
INSERT INTO `configuracoes` VALUES ('comissao_percentual','15','2026-12-09 13:42:56'),('mp_auto_payout','0','2026-12-09 13:42:56');
/*!40000 ALTER TABLE `configuracoes` ENABLE KEYS */;
UNLOCK TABLES;

LOCK TABLES `migrations` WRITE;
/*!40000 ALTER TABLE `migrations` DISABLE KEYS */;
INSERT INTO `migrations` VALUES (1,'2026-07-31-100000','App\\Database\\Migrations\\CreateUsuarios','default','App',1796834576,1),(2,'2026-07-31-100100','App\\Database\\Migrations\\CreatePerfisPrestador','default','App',1796834576,1),(3,'2026-07-31-100200','App\\Database\\Migrations\\CreateEnderecos','default','App',1796834576,1),(4,'2026-07-31-100300','App\\Database\\Migrations\\CreateAgendamentos','default','App',1796834576,1),(5,'2026-07-31-100400','App\\Database\\Migrations\\CreatePagamentos','default','App',1796834576,1),(6,'2026-07-31-100500','App\\Database\\Migrations\\CreateAvaliacoes','default','App',1796834576,1),(7,'2026-08-03-120000','App\\Database\\Migrations\\ExpandTiposServico','default','App',1796834576,1),(8,'2026-08-03-140000','App\\Database\\Migrations\\PagamentosMercadoPago','default','App',1796834576,1);
/*!40000 ALTER TABLE `migrations` ENABLE KEYS */;
UNLOCK TABLES;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

