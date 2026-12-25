# ⚡ Driftlist (`/driftlist/`) • Dynamic Family Task & Chore Web App

**Driftlist** is a modern, multi-tenant PHP & MySQL web application built by [TheScovells](https://scovell.xyz/) for families and teams based on **Cadence-Based Dynamic Decay** task management.

Driftlist replaces rigid calendar deadlines with mathematically normalized dynamic urgency, floating recurrence resets (zero-debt backlog), and effort-dampened priority scoring.

- **Live App:** [scovell.xyz/driftlist](https://scovell.xyz/driftlist/)
- **All Tools:** [scovell.xyz/tools-database](https://scovell.xyz/tools-database/)
- **Source Code License:** GPL 3.0
- **Written & Visual Content License:** CC BY-SA 4.0

---

## 🚀 Quick Start (Zero Config with SQLite)

Start the built-in PHP development server:

```bash
php -S localhost:8080 -t public
```

Open [http://localhost:8080](http://localhost:8080) in your browser:
1. Click **Sign In / Register**.
2. Create an account with your name and family household name.
3. Your household will automatically be initialized with 10 starter chores across daily, weekly, monthly, quarterly, and annual cadences.

---

## 🗄️ MySQL / MariaDB Configuration

To connect Driftlist to a MySQL database:

1. Copy `.env.example` to `.env`:
   ```bash
   cp .env.example .env
   ```
2. Set your MySQL credentials in `.env`:
   ```ini
   DB_DRIVER=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=cadence
   DB_USERNAME=your_mysql_user
   DB_PASSWORD=your_mysql_password
   ```
3. Driftlist automatically creates and migrates all necessary tables on startup.

---

## 🧠 Theoretical Foundations & Mathematics

### 1. Power-Law Frequency-Normalized Urgency ($U$)
High-frequency daily chores are prevented from overwhelming long-horizon safety maintenance:
$$U = \frac{\Delta t_{\text{elapsed}}}{T_{\text{target}}^{\gamma}} \quad (\gamma = 0.75)$$

### 2. Effort-Dampened & Importance-Weighted Priority Score ($S$)
$$S = \frac{U \cdot W}{\sqrt{\max(1, E) / 15}} \quad (W \in [0.5, 2.0] \text{, baseline } 15\text{m})$$

### 3. Sigmoidal Logistic Saturation Cap ($S_{\text{sat}}$)
To prevent overwhelming list paralysis for severely delayed routines:
$$S_{\text{saturated}} = \frac{10.0}{1 + \exp(-0.5 \cdot (S - 3.0))}$$

### 4. Floating Recurrence & Zero-Debt Architecture
- Completing a task resets its target window to $t_{\text{completed}} + T_{\text{target}}$.
- **Early Completion Grace Period**: Completions earlier than $30\%$ of the target interval log history as touch-ups without resetting the anchor date.
- **Virtual Snooze Offset**: Temporarily delays urgency without distorting historical decay analytics.
- **Soft Reset**: Restarts the decay timer after vacations without logging false completions.

---

## 👨‍👩‍👧‍👦 Multi-Tenancy & Family Collaboration

- **Household Workspaces**: Each family or group gets an isolated tenant workspace.
- **Invite Codes**: Easily invite partners, roommates, or family members via 8-character invite codes.
- **Chore Delegation**: Assign tasks to specific members or leave them in the shared household pool.
- **Family Leaderboard & Streaks**: Live activity feed, 30-day member contribution leaderboard, and consecutive day completion streaks.
- **Focus Queues**: Daily Energy Budget mode (🌱 Low 15m, ⚡ Med 45m, 🔥 High 90m) automatically selects the highest-urgency chores fitting your energy level.

---

## 🧪 Running Automated Tests

Run the mathematical engine tests:
```bash
php tests/CadenceEngineTest.php
```

Run the end-to-end multi-tenant integration tests:
```bash
php tests/MultiTenantTest.php
```

---

## 📁 Directory Structure

```
driftlist/
├── config/
│   └── config.php               # Environment & algorithm configuration
├── database/
│   └── schema.sql               # Database DDL (MySQL & SQLite compatible)
├── src/
│   ├── Database/
│   │   └── Database.php         # PDO connection & schema manager
│   ├── Engine/
│   │   └── CadenceEngine.php    # Dynamic prioritization mathematical engine
│   ├── Services/
│   │   ├── AuthService.php      # User registration, login, and sessions
│   │   ├── TenantService.php    # Multi-tenant households and invitations
│   │   ├── TaskService.php      # Scoped CRUD, completions, and presets
│   │   └── AnalyticsService.php # Family streaks, stats, and leaderboards
│   ├── Controllers/             # API request controllers
│   └── Http/
│       └── Router.php           # Routing and JSON API dispatching
├── public/
│   ├── index.php                # Web entry point & Single-Page App shell
│   └── assets/
│       ├── css/style.css        # Micro-interactions & animations
│       └── js/
│           ├── cadence-engine.js# Client-side live decay calculator
│           └── app.js           # Frontend UI state & interactions
└── tests/
    ├── CadenceEngineTest.php    # Math unit test suite
    └── MultiTenantTest.php      # Multi-tenant integration test suite
```
