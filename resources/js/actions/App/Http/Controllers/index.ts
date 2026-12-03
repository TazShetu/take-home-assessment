import DashboardController from './DashboardController'
import Teams from './Teams'
import GenerationController from './GenerationController'
import GenerationEstimateController from './GenerationEstimateController'
import Settings from './Settings'
const Controllers = {
    DashboardController: Object.assign(DashboardController, DashboardController),
Teams: Object.assign(Teams, Teams),
GenerationController: Object.assign(GenerationController, GenerationController),
GenerationEstimateController: Object.assign(GenerationEstimateController, GenerationEstimateController),
Settings: Object.assign(Settings, Settings),
}

export default Controllers