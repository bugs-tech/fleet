export const translations = {
  en: {
    dashboard: "Dashboard",
    vehicles: "Vehicles",
    maintenance: "Maintenance",
    reports: "Reports",
    alerts: "Alerts",
    users: "Users",
    audit: "Audit",
    logout: "Logout",
    executive_dashboard: "Executive Dashboard",
    fleet_overview: "Fleet Overview",
    maintenance_operations: "Maintenance Operations",
    monthly_totals: "Monthly Totals",
    trends: "Trends",
    performance: "Performance",
    pm_plans: "PM Plans",
    pm_due: "PM due"
  },

  fr: {
    dashboard: "Tableau de bord",
    vehicles: "Véhicules",
    maintenance: "Maintenance",
    reports: "Rapports",
    alerts: "Alertes",
    users: "Utilisateurs",
    audit: "Audit",
    logout: "Déconnexion",
    executive_dashboard: "Tableau exécutif",
    fleet_overview: "Vue flotte",
    maintenance_operations: "Opérations maintenance",
    monthly_totals: "Totaux mensuels",
    trends: "Tendances",
    performance: "Performance",
    pm_plans: "Maintenance preventive",
    pm_due: "Maintenance préventive à effectuer"
  }
};

export function t(key) {
  const lang = localStorage.getItem("lang") || "en";
  return translations[lang]?.[key] || key;
}