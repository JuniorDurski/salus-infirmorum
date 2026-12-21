-- Un agendamiento o una entrada pueden quedar sin profesional: lo toma quien lo atienda.
ALTER TABLE agendamientos MODIFY id_profesional INT UNSIGNED NULL;
