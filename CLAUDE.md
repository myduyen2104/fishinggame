# Game Câu Cá - Project Documentation

## Project Overview
This is a Vietnamese card game "Câu Cá" (Fishing) implemented as a web application using PHP and SQLite. The game follows traditional Vietnamese card game rules with a 52-card deck.

## Architecture

### Backend (PHP)
- **MVC Pattern**: Custom implementation with Controllers, Models, and Utilities
- **Database**: SQLite for game state persistence
- **Controllers**: GameController handles game logic and state management
- **Models**: GameState, Deck, Player, Card for core game objects
- **Utilities**: Helper class for common functions

### Frontend (JavaScript + Tailwind CSS)
- **game_core.js**: Core game logic and state management
- **game_ui.js**: UI rendering and user interactions
- **Tailwind CSS**: For styling the interface
- **GSAP**: For animations and transitions

### Database Schema
- **users**: User accounts
- **games**: Game rooms and state tracking
- **game_players**: Players in each game with their state
- **games_history**: Completed game records
- **games** table has a "locked" column to prevent rejoining completed games

## Recent Changes

### Game Over Logic Implementation
- Added score threshold checking (110/75/55 points for 2/3/4 players)
- Implemented score adjustment between winners and losers
- Transfer remaining pond cards to kinh bai player at game end
- Save game results to history when completed

### Room Locking Feature
- Added "locked" column to games table
- Prevent players from joining completed/locked rooms
- Automatically lock rooms when games finish

### Game History Tracking
- Added games_history table for storing completed game data
- Added methods to track player statistics
- User statistics tracking (games played, games won, average scores)

## Current Features
1. Complete game logic with proper scoring
2. Room creation and management
3. Player joining with position selection
4. Game state persistence in SQLite
5. Game history tracking
6. Room locking after game completion
7. User statistics tracking

## API Endpoints
- `/api.php?action=create_game` - Create new game room
- `/api.php?action=join_game` - Join existing game room
- `/api.php?action=start_game&game_id=ID` - Start game
- `/api.php?action=get_state&game_id=ID` - Get current game state
- `/api.php?action=play_turn` - Play a turn
- `/api.php?action=kinh_bai` - Perform kinh bai (cut the deck)

## Current Tasks
- [x] Core game logic
- [x] Room creation and management
- [x] Game state persistence in SQLite
- [x] Game history tracking
- [x] Score adjustments
- [x] Kinh bai functionality
- [x] User statistics tracking
- [x] Room locking after game completion
- [ ] Game history browsing UI
- [ ] Player statistics display
- [ ] Game cleanup mechanisms

## File Structure
```
/src
  /Controllers
    GameController.php          # Game logic and state management
  /Models
    GameState.php            # Game state database operations
    Deck.php               # Card deck management
    Player.php             # Player model
    Card.php              # Card model
  /Utils
    Helper.php             # Utility functions
/public
  /js
    game_core.js          # Core game logic
    game_ui.js            # UI rendering
  /css
    style.css             # Custom styles
  index.php              # Main game page
  api.php                # API endpoints
/migration
  setup_db.php           # Database setup
  add_constraints.php      # Database constraints
  add_room_locking.php   # Room locking migration
  add_locked_column.php  # Add locked column migration
```

## Implementation Status
- [x] Core game logic
- [x] Room creation and management
- [x] Game state persistence in SQLite
- [x] Game history tracking
- [x] Score adjustments
- [x] Kinh bai functionality
- [x] User statistics tracking
- [x] Room locking after game completion
- [ ] Game history browsing UI
- [ ] Player statistics display
- [ ] Game cleanup mechanisms

## Game Rules Implementation
- Supports 2-4 players with different card distributions
- Score thresholds: 110/75/55 points for 2/3/4 players to win
- Winners take points from losers based on threshold differences
- Kinh bai player gets remaining pond cards
- Games automatically locked when finished