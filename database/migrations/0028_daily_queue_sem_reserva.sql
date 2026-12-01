-- Leads que esperam o Claude (rodada forçada): o plano B não escreve por eles.
ALTER TABLE daily_queue ADD COLUMN sem_reserva TINYINT(1) NOT NULL DEFAULT 0 AFTER status;
