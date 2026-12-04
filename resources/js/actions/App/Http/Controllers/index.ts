import DashboardController from './DashboardController'
import Teams from './Teams'
import GenerationController from './GenerationController'
import GenerationEstimateController from './GenerationEstimateController'
import CreditPurchaseController from './CreditPurchaseController'
import Admin from './Admin'
import Settings from './Settings'
import PixelforgeWebhookController from './PixelforgeWebhookController'
const Controllers = {
    DashboardController: Object.assign(DashboardController, DashboardController),
Teams: Object.assign(Teams, Teams),
GenerationController: Object.assign(GenerationController, GenerationController),
GenerationEstimateController: Object.assign(GenerationEstimateController, GenerationEstimateController),
CreditPurchaseController: Object.assign(CreditPurchaseController, CreditPurchaseController),
Admin: Object.assign(Admin, Admin),
Settings: Object.assign(Settings, Settings),
PixelforgeWebhookController: Object.assign(PixelforgeWebhookController, PixelforgeWebhookController),
}

export default Controllers