import { registerDashboardWidget } from './mountDashboardWidget.js'

registerDashboardWidget(
	'pipelinq_recent_activities_widget',
	() =>
		import(
			/* webpackChunkName: "widget-recentActivitiesWidget" */ './views/widgets/RecentActivitiesWidget.vue'
		),
)
