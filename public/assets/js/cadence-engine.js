/**
 * Cadence Mathematics Engine (Client-Side)
 * Mirrors CadenceEngine.php for real-time reactivity and live decay meters.
 */
const CadenceMath = {
  GAMMA: 0.75,
  EFFORT_BASELINE: 15.0,
  S_MAX: 10.0,
  S_K: 0.5,
  S_0: 3.0,
  GRACE_PERIOD_THRESHOLD: 0.30,

  /**
   * Calculates priority score and decay status for a task
   */
  calculatePriorityScore(task, now = new Date()) {
    const anchorStr = task.last_completed_at || task.created_at || new Date().toISOString();
    const anchorDate = new Date(anchorStr);
    const nowTime = now.getTime();
    const anchorTime = anchorDate.getTime();

    const elapsedMs = Math.max(0, nowTime - anchorTime);
    let daysElapsed = elapsedMs / (1000 * 60 * 60 * 24);

    let isSnoozed = false;
    let effectiveDaysElapsed = daysElapsed;

    if (task.snoozed_until) {
      const snoozeTime = new Date(task.snoozed_until).getTime();
      if (snoozeTime > nowTime) {
        isSnoozed = true;
        const snoozeRemainingDays = (snoozeTime - nowTime) / (1000 * 60 * 60 * 24);
        effectiveDaysElapsed = Math.max(0, daysElapsed - snoozeRemainingDays);
      }
    }

    const cadenceDays = Math.max(0.1, parseFloat(task.cadence_days) || 1.0);
    const estimatedMinutes = Math.max(1, parseInt(task.estimated_minutes) || 15);
    const importanceWeight = Math.max(0.5, Math.min(2.0, parseFloat(task.importance_weight) || 1.0));

    // Power-law frequency normalization:
    // When not overdue (effectiveDaysElapsed <= cadenceDays), urgency scales linearly with decay progress: U = delta_t / T
    // When overdue (effectiveDaysElapsed > cadenceDays), overdue time accelerates via power-law: U = 1.0 + (delta_t - T) / (T ^ gamma)
    let urgencyRatio;
    if (effectiveDaysElapsed <= cadenceDays) {
      urgencyRatio = effectiveDaysElapsed / cadenceDays;
    } else {
      const overdueDays = effectiveDaysElapsed - cadenceDays;
      urgencyRatio = 1.0 + (overdueDays / Math.pow(cadenceDays, this.GAMMA));
    }

    // Effort dampening factor: sqrt(E / 15)
    const effortFactor = Math.sqrt(estimatedMinutes / this.EFFORT_BASELINE);

    // Base priority score
    const baseScore = (urgencyRatio * importanceWeight) / Math.max(0.1, effortFactor);

    // Asymptotic saturation cap with S(0) = 0
    let priorityScore;
    if (baseScore <= 2.0) {
      priorityScore = baseScore;
    } else {
      priorityScore = 2.0 + (this.S_MAX - 2.0) * (1.0 - Math.exp(-(baseScore - 2.0) / (this.S_MAX - 2.0)));
    }

    // Status mapping
    let status = 'fresh';
    if (urgencyRatio >= 2.0) {
      status = 'critical';
    } else if (urgencyRatio >= 1.0) {
      status = 'due';
    } else if (urgencyRatio >= 0.75) {
      status = 'approaching';
    }

    const decayPercent = Math.min(100.0, (daysElapsed / cadenceDays) * 100.0);
    const rawDecayRatio = daysElapsed / cadenceDays;
    const daysUntilDue = cadenceDays - daysElapsed;
    const isOverdue = daysElapsed >= cadenceDays;

    return {
      urgency_ratio: Number(urgencyRatio.toFixed(4)),
      priority_score: Number(priorityScore.toFixed(2)),
      days_elapsed: Number(daysElapsed.toFixed(2)),
      effective_days_elapsed: Number(effectiveDaysElapsed.toFixed(2)),
      status,
      decay_percent: Number(decayPercent.toFixed(1)),
      raw_decay_ratio: Number(rawDecayRatio.toFixed(3)),
      is_overdue: isOverdue,
      days_until_due: Number(daysUntilDue.toFixed(1)),
      is_snoozed: isSnoozed,
    };
  },

  /**
   * Generates a Focus Queue for a daily effort budget
   */
  generateFocusQueue(tasks, capacityMinutes) {
    const scored = tasks.map(t => ({
      ...t,
      ...this.calculatePriorityScore(t)
    }));

    scored.sort((a, b) => b.priority_score - a.priority_score);

    const focusTasks = [];
    let accumulated = 0;

    for (const task of scored) {
      const effort = task.estimated_minutes || 15;
      if (accumulated + effort <= capacityMinutes || focusTasks.length === 0) {
        focusTasks.push(task);
        accumulated += effort;
      }
      if (accumulated >= capacityMinutes) {
        break;
      }
    }

    return {
      tasks: focusTasks,
      total_minutes: accumulated,
      capacity_budget: capacityMinutes,
    };
  },

  /**
   * Formats relative due/overdue human readable string
   */
  formatDueText(taskMetrics, cadenceDays) {
    if (taskMetrics.is_snoozed) {
      return 'Snoozed';
    }
    if (taskMetrics.days_until_due < 0) {
      const overDays = Math.abs(taskMetrics.days_until_due);
      if (overDays < 1) {
        const hours = Math.round(overDays * 24);
        return `Overdue by ${hours} hr${hours === 1 ? '' : 's'}`;
      }
      const days = Math.round(overDays);
      return `Overdue by ${days} day${days === 1 ? '' : 's'}`;
    }
    if (taskMetrics.days_until_due <= 0.5) {
      return 'Due today';
    }
    const days = Math.round(taskMetrics.days_until_due);
    if (days === 1) {
      return 'Due tomorrow';
    }
    return `Due in ${days} days`;
  },

  /**
   * Returns Tailwind color classes based on task urgency status
   */
  getStatusBadgeStyle(status) {
    switch (status) {
      case 'critical':
        return {
          bg: 'bg-rose-500/15 dark:bg-rose-500/20',
          text: 'text-rose-600 dark:text-rose-400',
          border: 'border-rose-300 dark:border-rose-800/60',
          dot: 'bg-rose-500',
          progress: 'bg-rose-500',
          label: 'CRITICAL',
        };
      case 'due':
        return {
          bg: 'bg-orange-500/15 dark:bg-orange-500/20',
          text: 'text-orange-600 dark:text-orange-400',
          border: 'border-orange-300 dark:border-orange-800/60',
          dot: 'bg-orange-500',
          progress: 'bg-orange-500',
          label: 'DUE',
        };
      case 'approaching':
        return {
          bg: 'bg-amber-500/15 dark:bg-amber-500/20',
          text: 'text-amber-600 dark:text-amber-400',
          border: 'border-amber-300 dark:border-amber-800/60',
          dot: 'bg-amber-500',
          progress: 'bg-amber-500',
          label: 'APPROACHING',
        };
      case 'fresh':
      default:
        return {
          bg: 'bg-emerald-500/15 dark:bg-emerald-500/20',
          text: 'text-emerald-600 dark:text-emerald-400',
          border: 'border-emerald-300 dark:border-emerald-800/60',
          dot: 'bg-emerald-500',
          progress: 'bg-emerald-500',
          label: 'FRESH',
        };
    }
  }
};

window.CadenceMath = CadenceMath;
