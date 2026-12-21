
-- ------
-- BGA framework: Gregory Isabelli & Emmanuel Colin & BoardGameArena
-- ThatIsNotAHatGameProject implementation : © <Your name here> <Your email address here>
-- 
-- This code has been produced on the BGA studio platform for use on http://boardgamearena.com.
-- See http://en.boardgamearena.com/#!doc/Studio for more information.
-- -----

-- This is the file where you are describing the database schema of your game
-- Basically, you just have to export from PhpMyAdmin your table structure and copy/paste
-- this export here.
-- Note that the database itself and the standard tables ("global", "stats", "gamelog" and "player") are
-- already created and must not be created here

-- Note: The database schema is created from this file when the game starts. If you modify this file,
--       you have to restart a game to see your changes in database.

-- BGA Deck component storage. `card_location_arg` refers to a player only when
-- the location is `hand` or `penalty`; it is 0 while the card is in the deck.
CREATE TABLE IF NOT EXISTS `card` (
  `card_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `card_type` INT UNSIGNED NOT NULL,
  `card_type_arg` INT UNSIGNED NOT NULL DEFAULT 0,
  `card_location` VARCHAR(16) NOT NULL,
  `card_location_arg` INT UNSIGNED NOT NULL DEFAULT 0,
  `card_is_face_down` TINYINT(1) NOT NULL DEFAULT 0,
  `card_received_order` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`card_id`),
  KEY `location` (`card_location`, `card_location_arg`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 AUTO_INCREMENT=1;
